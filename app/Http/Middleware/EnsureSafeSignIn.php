<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Safety\SignIns;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** The owner's rules about signing in: how long, from where, and with a code from the phone (10.17). */
class EnsureSafeSignIn
{
    public function __construct(private readonly SignIns $signIns) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $name = (string) $request->route()?->getName();
        if (! $user instanceof User || str_starts_with($name, 'platform.')) {
            return $next($request);
        }
        $json = $request->expectsJson() && ! $request->inertia();
        $here = $this->signIns->here($request);
        $working = ! in_array($name, config('safety.not_working'), true) || ! ($json || $request->header('X-Inertia-Partial-Data'));
        if ($here && $here->user_id === $user->id && $name !== 'logout' && ($why = $this->signIns->over($here, $working))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $json ? response()->json(['message' => $why], 401) : redirect()->route('login')->with('error', $why);
        }
        $mine = $name === 'logout' || str_starts_with($name, 'password.') || str_starts_with($name, 'brand.');
        if (! $mine && $this->signIns->needsPhone($user, $here)) {
            $words = 'This business asks everybody with your work for a code from the phone. Connect your phone first.';

            return $json ? response()->json(['message' => $words], 403) : redirect()->route('password.two-step')->with('warning', $words);
        }
        if (! $mine && ! $user->is_support && ! $this->signIns->placeAllowed($name, $request->ip())) {
            $words = 'This screen can be opened only at the office.';

            return $json ? response()->json(['message' => $words], 403) : redirect()->route('dashboard')->with('error', $words);
        }

        return $next($request);
    }
}
