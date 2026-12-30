<?php

namespace App\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop screens exist only at a shop's address and our screens only at ours.
 * Screens about the server itself are never shown to a shop on a shared server.
 */
class EnsureBusinessContext
{
    public static function hostedOnly(string $name): bool
    {
        foreach (config('tenancy.hosted_screens') as $pattern) {
            if (fnmatch($pattern, $name)) {
                return true;
            }
        }

        return false;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $name = (string) $request->route()?->getName();
        $ours = str_starts_with($name, 'platform.');

        if (! config('tenancy.enabled')) {
            abort_if($ours || self::hostedOnly($name), 404);

            return $next($request);
        }

        abort_if($ours === (tenant() !== null), 404);
        abort_if(! $ours && in_array($name, config('tenancy.server_screens'), true), 404);

        return $next($request);
    }
}
