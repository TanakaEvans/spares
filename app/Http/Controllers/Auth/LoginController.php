<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\Services\TwoStep;
use App\Services\AuditLogService;
use App\Services\ExceptionAlerts;
use App\Services\HomeService;
use App\Services\Safety\WorkAccounts;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    private const CODE_MINUTES = 10;

    public function showLoginForm()
    {
        return Inertia::render('Auth/Login', ['workAccount' => app(WorkAccounts::class)->used()?->name]);
    }

    public function login(Request $request, SettingsService $settings, AuditLogService $audit, HomeService $home)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ]);

        $login = $request->login;
        $maxAttempts = (int) $settings->get('security.max_failed_attempts');
        $lockoutMinutes = (int) $settings->get('security.lockout_minutes');

        // SparesPro help comes in only through the door the owner opened, never with a password.
        $user = User::where('is_support', false)->where(fn ($q) => $q->where('email', $login)->orWhere('username', $login))->first();

        if ($user && ($wait = $this->locked($user, $lockoutMinutes))) {
            return back()->with('error', $wait);
        }

        if (! $user || ! Hash::check($request->password, $user->password)) {
            if ($user && $this->failed($user, $maxAttempts, $audit)) {
                return back()->with('error', "This account is now locked for {$lockoutMinutes} minute(s) after {$maxAttempts} failed attempts.");
            }

            return back()->withErrors([
                'login' => 'The provided credentials do not match our records.',
            ]);
        }

        if ($user->status !== 'active') {
            return back()->with('error', 'This account is inactive. Please contact an administrator.');
        }

        if (! app(WorkAccounts::class)->passwordAllowed($user)) {
            return back()->with('error', 'This business signs in with its work account only. Use the button for it.');
        }

        // The wrong tries are forgotten only after the code: else a stolen password would give endless tries at the code.
        if ($user->two_factor_confirmed_at) {
            return self::askForCode($request, $user);
        }

        return $this->enter($request, $user, $home);
    }

    /** Their own service has already asked for whatever it asks for. */
    public function withWorkAccount(Request $request, User $user): RedirectResponse
    {
        if ($wait = $this->locked($user, (int) app(SettingsService::class)->get('security.lockout_minutes'))) {
            return redirect()->route('login')->with('error', $wait);
        }
        $request->session()->put('work_account.used', true);

        return $this->enter($request, $user, app(HomeService::class));
    }

    /** The password was right; now the code from the phone. Nobody is signed in yet. */
    public static function askForCode(Request $request, User $user): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put('login.waiting', ['id' => $user->id, 'until' => now()->addMinutes(self::CODE_MINUTES)->getTimestamp()]);

        return redirect()->route('login.code');
    }

    public function code(Request $request): Response|RedirectResponse
    {
        return $this->waiting($request) ? Inertia::render('Auth/Code') : redirect()->route('login');
    }

    public function checkCode(Request $request, TwoStep $twoStep, SettingsService $settings, AuditLogService $audit, HomeService $home): RedirectResponse
    {
        $user = $this->waiting($request);
        if (! $user) {
            return redirect()->route('login')->with('error', 'That took too long. Please sign in again.');
        }
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $minutes = (int) $settings->get('security.lockout_minutes');
        if ($wait = $this->locked($user, $minutes)) {
            return redirect()->route('login')->with('error', $wait);
        }
        if ($twoStep->check($user, $code)) {
            return $this->enter($request, $user, $home);
        }
        if ($twoStep->useRecoveryCode($user, $code)) {
            $audit->record('user.recovery_code_used', $user, userId: $user->id);

            return $this->enter($request, $user, $home)->with('warning', 'You used a recovery code. It does not work again.');
        }
        if ($this->failed($user, (int) $settings->get('security.max_failed_attempts'), $audit)) {
            $request->session()->forget('login.waiting');

            return redirect()->route('login')->with('error', "Too many wrong codes. Try again in {$minutes} minute(s).");
        }

        return back()->withErrors(['code' => 'That code is not right, or it was used already. Wait for the next one.']);
    }

    private function enter(Request $request, User $user, HomeService $home): RedirectResponse
    {
        $user->update(['failed_login_attempts' => 0, 'locked_at' => null]);
        $request->session()->forget('login.waiting');
        Auth::login($user);
        $request->session()->regenerate();
        app(ExceptionAlerts::class)->signedIn($user);

        return redirect()->intended(route($home->landingRoute($user)));
    }

    private function waiting(Request $request): ?User
    {
        $waiting = $request->session()->get('login.waiting');
        if (! $waiting || $waiting['until'] < now()->getTimestamp()) {
            return null;
        }

        return User::where('status', 'active')->whereNotNull('two_factor_confirmed_at')->find($waiting['id']);
    }

    /** What to say to somebody who must wait; a lock ends by itself. */
    private function locked(User $user, int $minutes): ?string
    {
        $until = $user->locked_at?->copy()->addMinutes($minutes);
        if ($until?->isFuture()) {
            return 'This account is locked after too many failed attempts. Try again in '.(int) ceil(now()->diffInMinutes($until, false)).' minute(s) or ask an administrator.';
        }
        if ($until) {
            $user->update(['locked_at' => null, 'failed_login_attempts' => 0]);
        }

        return null;
    }

    /** @return bool true when this was one try too many */
    private function failed(User $user, int $most, AuditLogService $audit): bool
    {
        $user->increment('failed_login_attempts');
        if ($user->failed_login_attempts < $most) {
            return false;
        }
        $user->update(['locked_at' => now()]);
        $audit->record('user.locked', $user, null, ['failed_attempts' => $user->failed_login_attempts], 'Locked after too many failed logins', $user->id);

        return true;
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
