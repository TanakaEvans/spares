<?php

namespace App\Http\Middleware;

use App\Models\PortalUser;
use App\Services\EntitlementService;
use App\Services\FeatureService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Every page of the trade portal: is it open, and who is this? Knows nothing of the shop's own users. */
class PortalAccess
{
    private const NO_LOGIN = ['portal.login', 'portal.enter', 'portal.welcome', 'portal.choose'];

    public function __construct(private readonly FeatureService $features, private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        $status = $this->entitlements->status();
        if (! $this->features->enabled('sales.portal') || $status === 'closed') {
            return $this->say($request, 'Ordering online is switched off here. Please call us.', 404);
        }
        $name = (string) $request->route()?->getName();
        if (in_array($name, self::NO_LOGIN, true)) {
            return $next($request);
        }
        /** @var PortalUser|null $person */
        $person = Auth::guard('portal')->user();
        $since = (int) $request->session()->get('portal.since', 0);
        if (! $person || ! $person->welcome() || ($person->signed_out_at && $since < $person->signed_out_at->getTimestamp())) {
            Auth::guard('portal')->logout();

            return $request->expectsJson() && ! $request->inertia() ? response()->json(['message' => 'Please log in again.'], 401) : redirect()->route('portal.login');
        }
        // A shop that is behind with us goes on showing prices and papers, but takes no new work.
        if (! $request->isMethodSafe() && in_array($status, ['limited', 'paused'], true) && $name !== 'portal.logout') {
            return back()->with('error', 'We cannot take orders here at the moment. Please call us.');
        }
        if (! $person->last_seen_at || $person->last_seen_at->diffInMinutes(now()) >= 5) {
            PortalUser::whereKey($person->id)->update(['last_seen_at' => now()]);
        }

        return $next($request);
    }

    private function say(Request $request, string $what, int $status): Response
    {
        return $request->expectsJson() && ! $request->inertia() ? response()->json(['message' => $what], $status)
            : Inertia::render('Closed', ['message' => $what])->toResponse($request)->setStatusCode($status);
    }
}
