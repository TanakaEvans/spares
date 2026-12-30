<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SignIn;
use App\Models\User;
use App\Platform\Services\TwoStep;
use App\Services\AuditLogService;
use App\Services\Safety\SignIns;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** My sign-in: everybody may ask for a code from their phone after the password. */
class TwoStepController extends Controller
{
    public function __construct(private readonly TwoStep $twoStep, private readonly AuditLogService $audit, private readonly SignIns $signIns) {}

    public function show(Request $request): Response
    {
        $user = $this->person($request);
        $connecting = ! $user->two_factor_confirmed_at && $request->session()->get('two_step.connecting') === $user->id ? $user->two_factor_secret : null;

        return Inertia::render('Auth/TwoStep', [
            'on' => $user->two_factor_confirmed_at !== null,
            'codes_left' => count($user->recovery_codes ?? []),
            'secret' => $connecting,
            'qr' => $connecting ? (new QRCode)->render($this->twoStep->uri($connecting, $user->username, config('app.name'))) : null,
            'codes' => $request->session()->get('recovery_codes'),
            'must' => $this->signIns->needsPhone($user, $this->signIns->here($request)) || ($user->two_factor_confirmed_at && $this->must($user)),
            'places' => $this->signIns->of($user)->map(fn (SignIn $s) => $s->only('id', 'device', 'ip') + ['since' => $s->created_at->toIso8601String(), 'seen' => $s->seen_at->toIso8601String(), 'here' => $s->id === $this->signIns->here($request)?->id])->values(),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $user = $this->sure($request);
        abort_if($user->two_factor_confirmed_at !== null, 422);
        $user->forceFill(['two_factor_secret' => $this->twoStep->secret(), 'two_factor_last_step' => null])->saveQuietly();
        $request->session()->put('two_step.connecting', $user->id);

        return redirect()->route('password.two-step');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $this->person($request);
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        abort_if($user->two_factor_confirmed_at !== null || ! $user->two_factor_secret || $request->session()->get('two_step.connecting') !== $user->id, 422);
        if (! $this->twoStep->check($user, $code)) {
            return back()->withErrors(['code' => 'That code is not right. Check that the time on the phone is correct, and use the newest code.']);
        }
        $user->refresh()->forceFill(['two_factor_confirmed_at' => now()])->saveQuietly();
        $request->session()->forget('two_step.connecting');
        $this->audit->record('user.two_step_on', $user);

        return redirect()->route('password.two-step')->with('recovery_codes', $this->twoStep->newRecoveryCodes($user));
    }

    public function newCodes(Request $request): RedirectResponse
    {
        $user = $this->sure($request);
        abort_if($user->two_factor_confirmed_at === null, 422);
        $this->audit->record('user.recovery_codes_made', $user);

        return redirect()->route('password.two-step')->with('recovery_codes', $this->twoStep->newRecoveryCodes($user));
    }

    public function off(Request $request): RedirectResponse
    {
        $user = $this->sure($request);
        if ($this->must($user)) {
            return back()->with('error', 'This business asks for a code from your phone. For another phone, ask whoever looks after the people.');
        }
        $this->twoStep->forget($user);
        $this->audit->record('user.two_step_off', $user);

        return redirect()->route('password.two-step')->with('success', 'You sign in with your password only.');
    }

    public function endPlace(Request $request, SignIn $place): RedirectResponse
    {
        abort_unless($place->user_id === $this->person($request)->id, 404);
        $this->signIns->end($place, 'by hand');

        return back()->with('success', 'Signed out there.');
    }

    /** Would this person have to connect a phone when there was none? */
    private function must(User $user): bool
    {
        return $this->signIns->needsPhone((clone $user)->forceFill(['two_factor_confirmed_at' => null]), null);
    }

    private function person(Request $request): User
    {
        abort_if($request->user()->is_support, 403); // SparesPro help has no password of its own here

        return $request->user();
    }

    /** A screen left open is not enough to change how somebody signs in. */
    private function sure(Request $request): User
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'That is not your password.']);

        return $this->person($request);
    }
}
