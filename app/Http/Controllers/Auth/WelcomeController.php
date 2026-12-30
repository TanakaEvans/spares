<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\HomeService;
use App\Services\LoginLinkService;
use App\Services\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Where a one-time link lands: choose a password and start. */
class WelcomeController extends Controller
{
    public function show(string $token, LoginLinkService $links): Response
    {
        $link = $links->find($token);

        return Inertia::render('Auth/Welcome', [
            'token' => $token,
            'valid' => $link !== null,
            'person' => $link?->user->only(['name', 'username']),
        ]);
    }

    public function store(Request $request, string $token, LoginLinkService $links, PasswordPolicy $policy, HomeService $home): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'confirmed', $policy->rule()]]);
        $user = $links->use($token, $data['password'], $policy->expiresAt());
        if (! $user) {
            return back()->withErrors(['password' => 'This link has been used or is too old. Ask for a new one.']);
        }

        if ($user->two_factor_confirmed_at) {
            return LoginController::askForCode($request, $user); // a link replaces the password, not the phone
        }
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route($home->landingRoute($user))->with('success', 'Your password is set. Welcome!');
    }
}
