<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Http\Middleware\EnforceRoutePermission;
use App\Jobs\DoLongWork;
use App\Models\LongWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Long work goes on behind the screen, with its progress to be seen (docs/operations/speed-and-size.md).
 *
 * A controller asks first: `if ($later = $background->later($request, 'Invoices')) return $later;`. The person
 * then sees a page with the progress, and the queue worker makes the very same request again, as that person,
 * in that branch, with the same checks. So there is one way of doing the work, not two.
 */
class Background
{
    private const SAID = 'background.work';

    /** Null: do it now, because this already is the work behind the screen or because there is no queue. */
    public function later(Request $request, string $title): ?RedirectResponse
    {
        if (app()->bound(self::SAID) || config('queue.connections.'.config('queue.default').'.driver') === 'sync' || ! $request->user()) {
            return null;
        }
        $work = LongWork::create([
            'title' => $title, 'user_id' => $request->user()->id, 'route' => $request->route()->getName(), 'status' => 'waiting',
            'asked' => ['uri' => $request->getRequestUri(), 'method' => $request->method(), 'with' => $request->except('_token'),
                'branch' => array_filter(['branch.current' => session('branch.current'), 'branch.all' => session('branch.all'), 'branch.company' => session('branch.company')])],
        ]);
        DoLongWork::dispatch($work->id);

        return redirect()->route('work.show', $work);
    }

    /** Call it in the loop of long work. Costs nothing when nobody is watching. */
    public static function step(int $done, int $of = 0): void
    {
        if (app()->bound(self::SAID) && ($work = app(self::SAID)) instanceof LongWork) {
            File::ensureDirectoryExists($work->folder());
            File::put($work->folder()."/{$work->id}.json", json_encode(['done' => $done, 'of' => $of]));
        }
    }

    public function run(LongWork $work): void
    {
        // Whoever turns "waiting" into "busy" does it; anybody else leaves it alone.
        if (LongWork::whereKey($work->id)->where('status', 'waiting')->update(['status' => 'busy', 'started_at' => now()]) === 0) {
            return;
        }
        $before = ['request' => app('request'), 'user' => Auth::user()];
        app()->instance(self::SAID, $work);
        try {
            $answer = $this->again($work);
            $this->keep($work, $answer);
        } catch (Throwable $e) {
            $words = match (true) {
                $e instanceof DomainException => $e->userMessage(),
                $e instanceof ValidationException => collect($e->errors())->flatten()->first(),
                default => 'It stopped because of a fault. Nothing more is done. Try again, or ask for help.',
            };
            $work->fresh()->update(['status' => 'failed', 'words' => $words, 'finished_at' => now()]);
            Log::error('background.failed', ['work' => $work->id, 'route' => $work->route, 'error' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]);
        } finally {
            app()->forgetInstance(self::SAID);
            $this->nowWith($before['request']);
            $before['user'] ? Auth::setUser($before['user']) : Auth::forgetUser();
            app(BranchContext::class)->forget();
        }
    }

    private function again(LongWork $work): Response
    {
        $user = $work->user;
        abort_unless($user?->status === 'active' && ($user->hasRole('Superuser') || ! EnforceRoutePermission::enforcementActive() || $user->hasRouteAccess($work->route)), 403);
        $asked = $work->asked;
        $request = Request::create($asked['uri'], $asked['method'], $asked['with']);
        $session = new Store('work', new ArraySessionHandler(600));
        $session->start();
        $session->put($asked['branch'] ?? []);
        $request->setLaravelSession($session);
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => $user);
        $this->nowWith($request);
        Auth::setUser($user);
        app(BranchContext::class)->forget();

        return app(SubstituteBindings::class)->handle($request, fn () => Router::toResponse($request, $route->run()));
    }

    private function nowWith(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
        if ($request->hasSession()) {
            app('redirect')->setSession($request->session());
        }
    }

    private function keep(LongWork $work, Response $answer): void
    {
        $done = ['status' => 'done', 'finished_at' => now(), 'words' => null];
        if ($answer instanceof RedirectResponse) {
            $session = $answer->getSession() ?? request()->session();
            $wrong = $session->get('errors')?->first() ?: $session->get('error');
            $done = ['words' => $wrong ?: $session->get('success'), 'status' => $wrong ? 'failed' : 'done', 'link' => $answer->getTargetUrl()] + $done;
        } else {
            File::ensureDirectoryExists($work->folder());
            $done['file'] = "{$work->id}-".bin2hex(random_bytes(8));
            preg_match('/filename="?([^";]+)"?/', (string) $answer->headers->get('Content-Disposition'), $name);
            $done['file_name'] = $name[1] ?? 'list.csv';
            $out = fopen($work->folder().'/'.$done['file'], 'w');
            ob_start(function (string $some) use ($out) {
                fwrite($out, $some);

                return '';
            }, 65536);
            $answer instanceof StreamedResponse ? $answer->sendContent() : print $answer->getContent();
            ob_end_clean();
            fclose($out);
        }
        $work->update($done);
    }

    /** Files of long work are kept for a week. */
    public function clear(): void
    {
        LongWork::where('created_at', '<', now()->subDays(7))->chunkById(200, function ($old) {
            foreach ($old as $work) {
                File::delete(array_filter([$work->file ? $work->folder().'/'.$work->file : null, $work->folder()."/{$work->id}.json"]));
                $work->delete();
            }
        });
    }
}
