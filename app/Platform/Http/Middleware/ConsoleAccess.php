<?php

namespace App\Platform\Http\Middleware;

use App\Platform\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Every console page: signed in, second step done, and allowed for this role. */
class ConsoleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var PlatformUser|null $user */
        $user = Auth::guard('platform')->user();
        if (! $user || ! $user->active || $request->session()->get('console.two_step') !== $user->id) {
            Auth::guard('platform')->logout();

            return redirect()->route('platform.console.login');
        }
        abort_unless($user->may(substr((string) $request->route()->getName(), strlen('platform.console.'))), 403);

        return $next($request);
    }
}
