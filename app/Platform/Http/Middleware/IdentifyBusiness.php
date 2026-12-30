<?php

namespace App\Platform\Http\Middleware;

use App\Platform\Models\BusinessDomain;
use App\Platform\Tenancy\ContextBootstrapper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First thing on every request: which shop is this? Answered from the web
 * address only, never from anything the visitor sends. An unknown address gets
 * a friendly page and never falls back to some other business.
 */
class IdentifyBusiness
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('tenancy.enabled')) {
            return $next($request);
        }

        $before = tenant()?->getTenantKey();
        $host = strtolower($request->getHost());
        $base = strtolower((string) config('tenancy.base_domain'));

        if (in_array($host, [$base, "www.{$base}", config('tenancy.console_subdomain').'.'.$base], true)) {
            tenancy()->end();
            $this->forgetPeople($before, null);

            return $next($request);
        }

        $business = BusinessDomain::query()->where('domain', $host)->first()?->tenant;
        if (! $business || in_array($business->status, ['creating', 'deleted'], true)) {
            tenancy()->end();

            return response()->view('platform.unknown-shop', ['host' => $host, 'home' => $request->getScheme().'://'.$base], 404);
        }

        if ($business->shut_until?->isFuture()) {
            tenancy()->end();

            return response()->view('errors.503', [], 503, ['Retry-After' => 15]);
        }

        $request->attributes->set('business', $business->getTenantKey()); // where the visitor is signed in
        tenancy()->initialize($business);
        $this->forgetPeople($before, $business->getTenantKey());

        return $next($request);
    }

    /** A process that serves several shops in turn must not remember the last visitor. */
    private function forgetPeople(?string $before, ?string $now): void
    {
        if ($before !== $now) {
            ContextBootstrapper::forgetPeople();
        }
    }
}
