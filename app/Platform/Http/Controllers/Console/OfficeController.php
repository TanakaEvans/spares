<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Platform\Models\Announcement;
use App\Platform\Models\Business;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\Partner;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformApproval;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformPayment;
use App\Platform\Models\PlatformSetting;
use App\Platform\Models\PlatformUser;
use App\Platform\Models\Subscription;
use App\Platform\Services\BackupVault;
use App\Platform\Services\PlatformAudit;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\StaffService;
use App\Platform\Services\SubscriptionService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Rules, help requests, announcements, partners, our staff, approvals and what we did. */
class OfficeController extends Controller
{
    public function __construct(private readonly PlatformAudit $audit, private readonly PlatformRules $rules) {}

    // ── Rules and our own details ────────────────────────────────────────

    public function rules(): Response
    {
        return Inertia::render('Rules', [
            'rules' => collect(config('platform.rules'))->map(fn ($r, $k) => ['key' => $k, 'label' => $r['label'], 'type' => $r['type'], 'value' => $this->rules->get($k)])->values(),
            'server' => $this->settingFields(),
            'details' => collect(config('platform.details'))->map(fn ($r, $k) => ['key' => $k, 'label' => $r['label'], 'type' => $r['type'] ?? 'string', 'value' => $this->rules->detail($k)])->values(),
        ]);
    }

    /** Settings of the shops that are ours, and the limits we put on theirs. */
    private function settingFields(): array
    {
        $field = function (string $key, string $kind, string $label) {
            $d = config('settings_registry')[$key];
            $value = PlatformSetting::find("{$kind}.{$key}")?->value;

            return ['key' => "{$kind}.{$key}", 'label' => $label, 'type' => $d['type'],
                'value' => $value ?? ($kind === 'setting' ? app(SettingsService::class)->serialize($d['default'], $d['type']) : '')];
        };
        $label = fn (string $key) => config('settings_registry')[$key]['label'];

        return array_values(array_merge(
            array_map(fn ($k) => $field($k, 'setting', $label($k)), config('settings_owners.platform')),
            array_map(fn ($k, $side) => $field($k, 'limit', $label($k).(config('settings_registry')[$k]['type'] === 'bool' ? ' (always on)' : ($side === 'min' ? ' (at least; empty: the shop decides)' : ' (at most; empty: the shop decides)'))),
                array_keys(config('settings_owners.limits')), config('settings_owners.limits')),
        ));
    }

    /** @return array{0:array,1:array} before and after, of what changed */
    private function saveSettingFields(array $values): array
    {
        $settings = app(SettingsService::class);
        $before = $after = [];
        foreach ($this->settingFields() as $f) {
            if (! array_key_exists($f['key'], $values)) {
                continue;
            }
            [$kind, $key] = explode('.', $f['key'], 2);
            $d = config('settings_registry')[$key];
            $value = $values[$f['key']];
            $none = $kind === 'limit' && ($value === null || $value === '' || $value === false);
            if (! $none) {
                validator(['v' => $value], ['v' => array_merge(in_array('nullable', $d['rules'], true) ? [] : ['required'], $d['rules'], $kind === 'limit' && (config('settings_owners.limits')[$key] ?? null) === 'max' ? ['gt:0'] : [])], [], ['v' => $d['label']])->validate();
            }
            $value = $none ? '' : $settings->serialize($value, $d['type']);
            if ($value !== $f['value']) {
                [$before[$f['key']], $after[$f['key']]] = [$f['value'], $value];
                PlatformSetting::updateOrCreate(['key' => $f['key']], ['value' => $value]);
            }
        }

        return [$before, $after];
    }

    public function saveRules(Request $request): RedirectResponse
    {
        $data = $request->validate(['rules' => ['array'], 'server' => ['array'], 'details' => ['array'], 'reason' => ['required', 'string', 'max:500']]);
        [$before, $after] = $this->saveSettingFields($data['server'] ?? []);
        foreach (array_intersect_key($data['rules'] ?? [], config('platform.rules')) as $key => $value) {
            validator(['v' => $value], ['v' => config("platform.rules.{$key}.type") === 'int' ? ['required', 'integer', 'min:0', 'max:3650'] : ['required', 'regex:/^\d{1,3}(,\d{1,3})*$/']], [], ['v' => config("platform.rules.{$key}.label")])->validate();
            if ($this->rules->get($key) !== (string) $value) {
                [$before[$key], $after[$key]] = [$this->rules->get($key), $value];
                $this->rules->set('rule', $key, (string) $value);
            }
        }
        foreach (array_intersect_key($data['details'] ?? [], config('platform.details')) as $key => $value) {
            $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            if ($this->rules->detail($key) !== $value) {
                [$before[$key], $after[$key]] = [$this->rules->detail($key), $value];
                $this->rules->set('detail', $key, $value);
            }
        }
        if ($this->rules->detail('signup_open') === '1' && ($this->rules->detail('terms') === '' || $this->rules->detail('privacy') === '')) {
            $this->rules->set('detail', 'signup_open', '0');

            return back()->with('error', 'Saved, but sign-up stays closed: first fill in the terms and the privacy notice (from your lawyer).');
        }
        if ($after !== []) {
            $this->audit->record('rules.changed', null, $data['reason'], $before, $after);
        }

        return back()->with('success', 'Saved.');
    }

    // ── Help requests ────────────────────────────────────────────────────

    public function help(): Response
    {
        $names = Business::pluck('name', 'id');

        return Inertia::render('Help', ['requests' => HelpRequest::orderByRaw("case status when 'open' then 0 else 1 end")->latest('id')->limit(200)->get()
            ->map(fn ($r) => $r->only('id', 'business_id', 'person', 'contact', 'message', 'screen', 'release', 'health', 'status', 'answer') + ['business' => $names[$r->business_id] ?? '(deleted)', 'when' => $r->created_at->diffForHumans()])]);
    }

    public function answer(Request $request, HelpRequest $help): RedirectResponse
    {
        $data = $request->validate(['answer' => ['required', 'string', 'max:4000']]);
        $help->update(['answer' => $data['answer'], 'status' => 'answered', 'answered_at' => $help->answered_at ?? now(), 'answered_by' => Auth::guard('platform')->id()]);
        $this->audit->record('help.answered', $help->business_id);
        if (filter_var($help->contact, FILTER_VALIDATE_EMAIL)) {
            Mail::raw("Hello {$help->person},\n\n{$data['answer']}\n\nYou asked: {$help->message}", fn ($m) => $m->to($help->contact)->subject('Answer from SparesPro'));
        }

        return back()->with('success', 'Answered.');
    }

    // ── Announcements ────────────────────────────────────────────────────

    public function announcements(): Response
    {
        return Inertia::render('Announcements', ['announcements' => Announcement::latest('id')->limit(50)->get(), 'plans' => Plan::pluck('name', 'key')]);
    }

    public function announce(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:2000'], 'audience' => ['required', 'in:all,plan,release'],
            'audience_value' => ['nullable', 'required_unless:audience,all', 'string', 'max:80'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at']]);
        Announcement::create($data);
        $this->audit->record('announcement.made', null, $data['title']);

        return back()->with('success', 'Shops see it from the starting time.');
    }

    public function stopAnnouncement(Announcement $announcement): RedirectResponse
    {
        $announcement->update(['ends_at' => now()]);

        return back()->with('success', 'Stopped.');
    }

    // ── Partners ─────────────────────────────────────────────────────────

    public function partners(): Response
    {
        return Inertia::render('Partners', ['partners' => Partner::orderBy('name')->get()->map(fn ($p) => $p->toArray() + ['link' => 'https://'.config('tenancy.base_domain').'/join/'.$p->code, 'shops' => Subscription::where('partner_id', $p->id)->count()])]);
    }

    public function savePartner(Request $request, ?Partner $partner = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'code' => ['required', 'alpha_dash', 'max:30', Rule::unique('central.partners', 'code')->ignore($partner)],
            'email' => ['nullable', 'email'], 'commission_pct' => ['required', 'numeric', 'min:0', 'max:50'], 'active' => ['boolean'], 'reason' => ['required', 'string', 'max:500']]);
        $fields = collect($data)->except('reason')->all();
        $partner ? $partner->update($fields) : Partner::create($fields);
        $this->audit->record('partner.saved', null, $data['reason'], null, $fields);

        return back()->with('success', 'Saved.');
    }

    /** What a partner sees: only their own shops and what they earn. */
    public function partnerHome(SubscriptionService $subscriptions): Response
    {
        $partner = Auth::guard('platform')->user()->partner ?? abort(403);
        $subs = Subscription::with('planVersion.plan', 'business')->where('partner_id', $partner->id)->get();
        // Commission is on money received, before VAT.
        $paid = PlatformPayment::whereIn('business_id', $subs->pluck('business_id'))->get();
        $rate = $this->rules->vatRate();

        return Inertia::render('PartnerHome', [
            'partner' => $partner->only('name', 'commission_pct') + ['link' => 'https://'.config('tenancy.base_domain').'/join/'.$partner->code],
            'shops' => $subs->map(fn ($s) => ['name' => $s->business?->name, 'plan' => $s->planVersion->plan->name, 'status' => $s->status, 'since' => $s->created_at->toDateString()]),
            'months' => $paid->groupBy(fn ($p) => $p->received_on->format('Y-m'))->sortKeysDesc()->take(12)
                ->map(fn ($g) => ['paid' => round($g->sum('amount') / (1 + $rate / 100), 2), 'commission' => round($g->sum('amount') / (1 + $rate / 100) * $partner->commission_pct / 100, 2)]),
        ]);
    }

    // ── Our staff ────────────────────────────────────────────────────────

    public function staff(): Response
    {
        return Inertia::render('Staff', ['staff' => PlatformUser::with('partner:id,name')->orderBy('name')->get()->map(fn ($u) => $u->only('id', 'name', 'email', 'role', 'active') + ['partner' => $u->partner?->name, 'ready' => $u->two_factor_confirmed_at !== null, 'last' => $u->last_login_at?->diffForHumans()]),
            'roles' => StaffService::ROLES, 'partners' => Partner::where('active', true)->get(['id', 'name'])]);
    }

    public function addStaff(Request $request, StaffService $staff): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', Rule::unique('central.platform_users', 'email')], 'role' => ['required', Rule::in(array_keys(StaffService::ROLES))],
            'partner_id' => ['nullable', Rule::exists('central.partners', 'id')], 'reason' => ['required', 'string', 'max:500']]);
        $link = $staff->add($data['name'], $data['email'], $data['role'], $data['role'] === 'partner' ? (int) ($data['partner_id'] ?? 0) ?: null : null);
        $this->audit->record('staff.added', null, $data['reason'], null, collect($data)->except('reason')->all());

        return back()->with('link', $link);
    }

    public function changeStaff(Request $request, PlatformUser $user, StaffService $staff): RedirectResponse
    {
        $data = $request->validate(['do' => ['required', 'in:link,stop,start'], 'reason' => ['required', 'string', 'max:500']]);
        $this->audit->record("staff.{$data['do']}", null, $data['reason'], null, ['email' => $user->email]);
        if ($data['do'] === 'link') {
            return back()->with('link', $staff->link($user));
        }
        $staff->setActive($user, $data['do'] === 'start');

        return back()->with('success', 'Done.');
    }

    // ── Two people for dangerous work ────────────────────────────────────

    public function approvals(): Response
    {
        $names = Business::pluck('name', 'id');

        return Inertia::render('Approvals', ['approvals' => PlatformApproval::with('asker:id,name')->latest('id')->limit(100)->get()
            ->map(fn ($a) => $a->only('id', 'kind', 'business_id', 'details', 'reason', 'status', 'result') + ['business' => $names[$a->business_id] ?? '(deleted)', 'by' => $a->asker->name, 'mine' => $a->asked_by === Auth::guard('platform')->id(), 'when' => $a->created_at->diffForHumans()])]);
    }

    public function askApproval(Request $request, Business $business, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:restore,erase'], 'file' => ['required_if:kind,restore', 'nullable', 'string', 'regex:/^[A-Za-z0-9._-]+$/'], 'reason' => ['required', 'string', 'max:500']]);
        if ($data['kind'] === 'erase') {
            $sub = $subscriptions->for($business->id);
            if (! $sub || $subscriptions->statusOn($sub) !== 'closed' || ($sub->closed_on ?? $sub->cancel_on)->addDays($this->rules->int('keep_data_days', $sub))->gte(today())) {
                return back()->with('error', 'Only a closed business whose keeping time is over can be deleted.');
            }
        }
        PlatformApproval::create(['kind' => $data['kind'], 'business_id' => $business->id, 'details' => ['file' => $data['file'] ?? null, 'name' => $business->name], 'reason' => $data['reason'], 'asked_by' => Auth::guard('platform')->id()]);
        $this->audit->record("{$data['kind']}.asked", $business->id, $data['reason']);

        return back()->with('success', 'Asked. A second person must agree under Two-person work.');
    }

    public function decide(Request $request, PlatformApproval $approval, BackupVault $vault, ProvisionBusiness $provision): RedirectResponse
    {
        $data = $request->validate(['agree' => ['required', 'boolean']]);
        $me = Auth::guard('platform')->id();
        // Taken in one step, so two clicks cannot do it twice; never by the person who asked.
        $status = $data['agree'] ? 'working' : 'refused';
        if (PlatformApproval::whereKey($approval->id)->where('status', 'waiting')->where('asked_by', '!=', $me)->update(['status' => $status, 'decided_by' => $me]) === 0) {
            return back()->with('error', 'Somebody other than the person who asked must agree.');
        }
        $this->audit->record("{$approval->kind}.{$status}", $approval->business_id, $approval->reason);
        if (! $data['agree']) {
            return back()->with('success', 'Refused.');
        }
        try {
            $business = Business::findOrFail($approval->business_id);
            if ($approval->kind === 'restore') {
                $file = config('tenancy.central_storage')."/businesses/{$business->id}/app/backups/".basename($approval->details['file']);
                $result = 'Put back. The state just before is kept in '.basename($vault->restore($business, $file));
            } else {
                $provision->erase($business);
                $result = 'Deleted. Copies in the second backup location expire by themselves.';
            }
            $approval->update(['status' => 'done', 'result' => $result]);
        } catch (\Throwable $e) {
            $approval->update(['status' => 'failed', 'result' => $e->getMessage()]);

            return back()->with('error', "It failed: {$e->getMessage()}");
        }

        return back()->with('success', $result);
    }

    public function audit(Request $request): Response
    {
        $staff = PlatformUser::pluck('name', 'id');
        $names = Business::pluck('name', 'id');

        return Inertia::render('Audit', ['logs' => PlatformAuditLog::latest('id')->paginate(50)->through(fn ($l) => $l->only('id', 'event', 'reason', 'before', 'after') + ['by' => $staff[$l->platform_user_id] ?? 'the system', 'business' => $names[$l->business_id] ?? $l->business_id, 'when' => $l->created_at->toDateTimeString()])]);
    }
}
