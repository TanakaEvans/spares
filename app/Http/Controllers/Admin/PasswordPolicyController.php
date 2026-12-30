<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkAccount;
use App\Platform\Exceptions\RefusedException;
use App\Services\AuditLogService;
use App\Services\FeatureService;
use App\Services\Safety\ClearOld;
use App\Services\Safety\SignIns;
use App\Services\Safety\WorkAccounts;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\IpUtils;

/** Sign-in and safety (10.8, 10.17): passwords, the code from the phone, work accounts, places, and how long things are kept. */
class PasswordPolicyController extends Controller
{
    private const PASSWORDS = ['security.password_min_length', 'security.password_require_mixed_case', 'security.password_require_number', 'security.password_expiry_days', 'security.max_failed_attempts', 'security.lockout_minutes'];

    private const SIGN_IN = ['security.two_step_for', 'security.most_places', 'security.idle_minutes', 'security.office_addresses'];

    public function index(Request $request, SettingsService $s, FeatureService $features, SignIns $signIns): Response
    {
        $account = WorkAccount::first();

        return Inertia::render('Admin/PasswordPolicy/Index', [
            'settings' => $s->forScreen(self::PASSWORDS),
            'signIn' => $s->forScreen(self::SIGN_IN),
            'keep' => $s->forScreen($this->keep()),
            'myAddress' => $request->ip(),
            'withoutPhone' => User::where('status', 'active')->where('is_support', false)->whereNull('two_factor_confirmed_at')->orderBy('name')->get()->filter(fn (User $u) => $signIns->needsPhone($u, null))->pluck('name')->take(20)->values(),
            'workAccount' => $features->enabled('business.work_account') && $request->user()->hasRole('Superuser') ? ['now' => $account?->only('name', 'issuer', 'client_id', 'only'), 'back' => route('login.work.back')] : null,
        ]);
    }

    public function update(Request $request, SettingsService $s): RedirectResponse
    {
        $values = $request->validate(['values' => ['required', 'array']])['values'];
        if (array_key_exists('security.office_addresses', $values)) {
            $list = SignIns::addresses($values['security.office_addresses']);
            $wrong = array_filter($list, fn ($a) => ! SignIns::isAddress($a));
            if ($wrong) {
                throw ValidationException::withMessages(['values.security.office_addresses' => 'Not an address: '.implode(', ', $wrong).'.']);
            }
            if ($list && ! IpUtils::checkIp((string) $request->ip(), $list)) {
                throw ValidationException::withMessages(['values.security.office_addresses' => "Your own address, {$request->ip()}, is not in the list. You would lock yourself out."]);
            }
            $values['security.office_addresses'] = implode("\n", $list);
        }
        $s->save($values, null, $request->user()->id, [...self::PASSWORDS, ...self::SIGN_IN, ...$this->keep()]);

        return back()->with('success', 'Saved.');
    }

    /** How much would go, before anybody decides. */
    public function wouldGo(Request $request, ClearOld $clear): JsonResponse
    {
        return response()->json($clear->wouldGo($request->validate(['years' => ['required', 'array:'.implode(',', array_keys(ClearOld::YEARS))], 'years.*' => ['nullable', 'integer', 'between:0,50']])['years']));
    }

    /** Only the owner: whoever chooses the service could otherwise come in as anybody. */
    public function workAccount(Request $request, WorkAccounts $accounts, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->hasRole('Superuser') && app(FeatureService::class)->enabled('business.work_account'), 403);
        $now = WorkAccount::first();
        $data = $request->validate(['name' => ['required', 'string', 'max:40'], 'issuer' => ['required', 'url', 'max:300'], 'client_id' => ['required', 'string', 'max:300'], 'client_secret' => [$now ? 'nullable' : 'required', 'string', 'max:500'], 'only' => ['required', 'boolean']]);
        $data['issuer'] = rtrim($data['issuer'], '/');
        try {
            $accounts->about($data['issuer']);
        } catch (RefusedException $e) {
            return back()->withErrors(['issuer' => $e->userMessage()]);
        }
        if ($now && $now->issuer !== $data['issuer'] && blank($data['client_secret'] ?? null)) {
            return back()->withErrors(['client_secret' => 'Another service needs its own secret.']);
        }
        $before = $now?->only('name', 'issuer', 'client_id', 'only');
        $account = WorkAccount::updateOrCreate(['id' => $now?->id], array_filter($data, fn ($v) => $v !== null));
        $audit->record('safety.work_account', $account, $before, $account->only('name', 'issuer', 'client_id', 'only'), null, $request->user()->id);

        return back()->with('success', "People can now sign in with {$account->name}.");
    }

    public function dropWorkAccount(Request $request, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->hasRole('Superuser'), 403);
        if ($account = WorkAccount::first()) {
            $audit->record('safety.work_account_removed', $account, $account->only('name', 'issuer'), null, null, $request->user()->id);
            $account->delete();
        }

        return back()->with('success', 'Everybody signs in with a password again.');
    }

    /** @return list<string> */
    private function keep(): array
    {
        return array_values(ClearOld::YEARS);
    }
}
