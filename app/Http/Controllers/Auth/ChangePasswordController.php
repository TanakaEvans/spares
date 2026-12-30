<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\HomeService;
use App\Services\PasswordPolicy;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class ChangePasswordController extends Controller
{
    public function show()
    {
        return Inertia::render('Auth/ChangePassword');
    }

    public function update(Request $request, PasswordPolicy $policy, HomeService $home)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', $policy->rule()],
        ]);

        $request->user()->update([
            'password' => Hash::make($request->password),
            'password_changed_at' => now(),
            'password_expires_at' => $policy->expiresAt(),
        ]);

        return redirect()->route($home->landingRoute($request->user()))
            ->with('success', 'Password changed successfully!');
    }
}
