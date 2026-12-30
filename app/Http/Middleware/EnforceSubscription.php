<?php

namespace App\Http\Middleware;

use App\Platform\Models\SupportVisit;
use App\Services\AuditLogService;
use App\Services\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a shop may still do when it is behind with payment (docs/product/11
 * §11.6), and what somebody from SparesPro may do while helping. A late shop
 * can always sell and always read.
 */
class EnforceSubscription
{
    public function __construct(private readonly EntitlementService $entitlements, private readonly AuditLogService $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $name = (string) $request->route()?->getName();
        if (! $request->user()) {
            return $next($request);
        }
        if ($request->user()->is_support && ($stop = $this->visit($request, $name))) {
            return $stop;
        }

        $reading = $request->isMethodSafe();
        $status = $this->entitlements->status();
        $stopped = match ($status) {
            'limited' => ! $reading && ! $this->matches($name, 'limited_may'),
            'paused' => ! $reading,
            'closed' => true,
            default => false,
        };
        if (! $stopped || $this->matches($name, 'always_may')) {
            return $next($request);
        }

        $message = match ($status) {
            'limited' => ! tenant() ? 'The SparesPro licence has ended. New orders and changes wait for the new licence. You can still sell and take money.'
                : 'New orders and changes are stopped until the SparesPro invoice is paid. You can still sell and take money.',
            'paused' => 'This shop is paused until the SparesPro invoice is paid. You can still read, print and download everything.',
            default => 'This shop is closed. The owner can download the data.',
        };
        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json(['message' => $message], 403);
        }

        return $reading
            ? ($request->user()->hasRole('Superuser') ? redirect()->route('my-business.plan') : response()->view('platform.closed-shop', [], 403))
            : back()->with('error', $message);
    }

    private function visit(Request $request, string $name): ?Response
    {
        $visit = SupportVisit::find($request->session()->get('support_visit'));
        if (! $visit?->isOpen()) {
            $request->user()->update(['status' => 'inactive']);
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->with('error', 'The support visit is over.');
        }
        if ($name !== 'logout' && $this->matches($name, 'support_may_not')) {
            abort(403, 'Not during a support visit.');
        }
        if (! $request->isMethodSafe()) {
            $this->audit->record('support.action', null, null, ['screen' => $name], $request->user()->name, $request->user()->id);
        }

        return null;
    }

    private function matches(string $name, string $list): bool
    {
        foreach (config("platform.{$list}") as $pattern) {
            if (fnmatch($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}
