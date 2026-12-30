<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Somebody switched off, or signed out everywhere, is out at the next click. */
class EnsureStillSignedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ($user->status !== 'active'
            || ($user->signed_out_at && (int) $request->session()->get('signed_in_at', 0) < $user->signed_out_at->getTimestamp()))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() && ! $request->inertia()
                ? response()->json(['message' => 'Please sign in again.'], 401)
                : redirect()->route('login')->with('error', 'Please sign in again.');
        }

        return $next($request);
    }
}
