<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Platform\Models\PlatformUser;
use App\Platform\Services\PlatformAudit;
use App\Platform\Services\TwoStep;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Password, then a code from the phone. There is no way in without both. */
class LoginController extends Controller
{
    private const TRIES = 5;

    private const LOCK_MINUTES = 15;

    public function __construct(private readonly TwoStep $twoStep, private readonly PlatformAudit $audit) {}

    public function show(): Response
    {
        return Inertia::render('Login');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = PlatformUser::where('email', $data['email'])->first();
        $ok = Hash::check($data['password'], $user->password ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if (! $user || ! $ok || ! $user->active || $user->locked_until?->isFuture()) {
            $this->failed($user);

            return back()->withErrors(['email' => 'That did not work. After five wrong tries you must wait fifteen minutes.']);
        }
        $request->session()->put('console.waiting', $user->id);

        return redirect()->route('platform.console.code');
    }

    public function code(Request $request): Response|RedirectResponse
    {
        return $this->waiting($request) ? Inertia::render('Code') : redirect()->route('platform.console.login');
    }

    public function checkCode(Request $request): RedirectResponse
    {
        $user = $this->waiting($request);
        if (! $user) {
            return redirect()->route('platform.console.login');
        }
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        if ($user->locked_until?->isFuture() || ! ($this->twoStep->check($user, $code) || $this->twoStep->useRecoveryCode($user, $code))) {
            $this->failed($user);

            return back()->withErrors(['code' => 'That code is not right, or it was used already. Wait for the next one.']);
        }

        return $this->enter($request, $user);
    }

    /** First time: choose a password and connect a phone. */
    public function invite(Request $request, string $token): Response
    {
        $user = $this->invited($token);
        if ($user && ! $user->two_factor_secret) {
            $user->update(['two_factor_secret' => $this->twoStep->secret()]);
        }

        return Inertia::render('Invite', [
            'token' => $token, 'valid' => $user !== null, 'person' => $user?->only('name', 'email'),
            'secret' => $user?->two_factor_secret,
            'qr' => $user ? (new QRCode)->render($this->twoStep->uri($user->two_factor_secret, $user->email)) : null,
        ]);
    }

    public function acceptInvite(Request $request, string $token): RedirectResponse
    {
        $user = $this->invited($token) ?? abort(404);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()], 'code' => ['required', 'string']]);
        if (! $this->twoStep->check($user, $data['code'])) {
            return back()->withErrors(['code' => 'That code is not right. Check that the time on the phone is correct.']);
        }
        $user->refresh()->update(['password' => $data['password'], 'two_factor_confirmed_at' => now(), 'invite_hash' => null, 'invite_expires_at' => null]);
        $codes = $this->twoStep->newRecoveryCodes($user);

        return $this->enter($request, $user)->with('recovery_codes', $codes);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('platform.console.login');
    }

    private function enter(Request $request, PlatformUser $user): RedirectResponse
    {
        Auth::guard('platform')->login($user);
        $request->session()->regenerate();
        $request->session()->forget('console.waiting');
        $request->session()->put('console.two_step', $user->id);
        $user->update(['failed_attempts' => 0, 'locked_until' => null, 'last_login_at' => now()]);
        $this->audit->record('staff.login');

        return redirect()->route($user->role === 'partner' ? 'platform.console.partner.home' : 'platform.console.today');
    }

    private function waiting(Request $request): ?PlatformUser
    {
        $user = PlatformUser::where('active', true)->find($request->session()->get('console.waiting'));

        return $user?->two_factor_confirmed_at ? $user : null;
    }

    private function invited(string $token): ?PlatformUser
    {
        return PlatformUser::where('invite_hash', hash('sha256', $token))->where('invite_expires_at', '>', now())->where('active', true)->first();
    }

    private function failed(?PlatformUser $user): void
    {
        if (! $user) {
            return;
        }
        $user->increment('failed_attempts');
        if ($user->failed_attempts >= self::TRIES) {
            $user->update(['failed_attempts' => 0, 'locked_until' => now()->addMinutes(self::LOCK_MINUTES)]);
            $this->audit->record('staff.locked', null, $user->email);
        }
    }
}
