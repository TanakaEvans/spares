<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Platform\Models\Addon;
use App\Platform\Models\Business;
use App\Platform\Models\BusinessException;
use App\Platform\Models\BusinessNote;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\Partner;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformApproval;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\PlatformPayment;
use App\Platform\Models\Subscription;
use App\Platform\Models\SupportVisit;
use App\Platform\Models\UsageSnapshot;
use App\Platform\Services\Addresses;
use App\Platform\Services\AgreedService;
use App\Platform\Services\BackupVault;
use App\Platform\Services\BillingService;
use App\Platform\Services\PlatformAudit;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\SubscriptionService;
use App\Platform\Services\SupportService;
use App\Platform\Services\TestCopy;
use App\Services\LoginLinkService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** One page per customer. Every action needs a reason and is recorded. */
class BusinessController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly PlatformAudit $audit,
        private readonly PlatformRules $rules,
    ) {}

    public function index(Request $request): Response
    {
        $show = $request->string('show')->toString();
        $search = $request->string('q')->trim()->toString();
        $subs = Subscription::with('planVersion.plan', 'partner')->get()->keyBy('business_id');
        $quietSince = now()->subDays($this->rules->int('quiet_days'));
        $latest = UsageSnapshot::whereIn('id', UsageSnapshot::selectRaw('max(id)')->groupBy('business_id'))->get()->keyBy('business_id');

        $rows = Business::with('domains')->where('status', '!=', 'creating')->whereNull('practice_of')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")->orWhere('contact_email', 'like', "%{$search}%")))
            ->orderBy('name')->get()
            ->map(function (Business $b) use ($subs, $latest, $quietSince) {
                $sub = $subs[$b->id] ?? null;
                $use = $latest[$b->id] ?? null;

                return [
                    'id' => $b->id, 'name' => $b->name, 'address' => $b->domains->first()?->domain, 'status' => $sub->status ?? 'private',
                    'plan' => $sub?->planVersion->plan->name, 'partner' => $sub?->partner?->name, 'health' => $b->last_health, 'release' => $b->release,
                    'last_active' => $use?->last_activity_at?->diffForHumans(), 'quiet' => $use !== null && ($use->last_activity_at?->lt($quietSince) ?? $b->created_at->lt($quietSince)),
                    'trial_ends_on' => $sub && ! $sub->period_starts_on ? $sub->trial_ends_on?->toDateString() : null,
                ];
            })
            ->filter(fn ($r) => match ($show) {
                '' => true,
                'behind' => in_array($r['status'], ['late', 'limited', 'paused'], true),
                'quiet' => $r['quiet'] && $r['status'] !== 'closed',
                'red' => $r['health'] === 'fail',
                default => $r['status'] === $show,
            })->values();

        return Inertia::render('Businesses/Index', ['businesses' => $rows, 'filters' => ['q' => $search, 'show' => $show], 'plans' => $this->planChoices(), 'countries' => array_map(fn ($c) => $c['name'], config('countries.packs'))]);
    }

    public function show(Business $business): Response
    {
        $sub = $this->subscriptions->for($business->id);
        $use = UsageSnapshot::where('business_id', $business->id)->latest('taken_on')->first();

        return Inertia::render('Businesses/Show', [
            'business' => [
                'id' => $business->id, 'name' => $business->name, 'url' => $business->url(), 'contact_name' => $business->contact_name, 'contact_email' => $business->contact_email,
                'contact_phone' => $business->contact_phone, 'release' => $business->release, 'wave' => $business->wave, 'health' => $business->last_health,
                'last_backup' => $business->last_backup_at?->diffForHumans(), 'since' => $business->created_at->toDateString(), 'reference' => BillingService::reference($business->id),
                'last_active' => $use?->last_activity_at?->diffForHumans(),
            ],
            'subscription' => $sub ? [
                'status' => $this->subscriptions->statusOn($sub), 'plan' => $sub->planVersion->plan->name, 'version' => $sub->planVersion->version, 'newest' => $sub->planVersion->plan->current()?->version,
                'plan_id' => $sub->planVersion->plan_id, 'period' => $sub->period, 'price' => $this->subscriptions->price($sub), 'lines' => $this->subscriptions->lines($sub),
                'trial' => $sub->period_starts_on === null, 'trial_ends_on' => $sub->trial_ends_on?->toDateString(), 'paid_until' => $sub->period_ends_on?->toDateString(),
                'next_plan' => $sub->nextPlanVersion?->plan->name, 'cancel_on' => $sub->cancel_on?->toDateString(), 'cancel_reason' => $sub->cancel_reason,
                'pause_reason' => $sub->pause_reason, 'discount_pct' => $sub->discount_pct, 'discount_until' => $sub->discount_until?->toDateString(), 'credit' => $sub->credit,
                'partner' => $sub->partner?->name, 'by_us' => $sub->paused_at !== null,
                'items' => $sub->items->map(fn ($i) => ['id' => $i->id, 'name' => $i->addon->name, 'price' => $i->price_month, 'free_until' => $i->free_until?->toDateString(), 'ends_on' => $i->ends_on?->toDateString()]),
            ] : null,
            'limits' => $sub ? collect(config('platform.limits'))->map(fn ($label, $key) => ['label' => $label, 'used' => (int) $use?->{$key}, 'limit' => $this->subscriptions->limit($sub, $key)])->values() : [],
            'exceptions' => BusinessException::where('business_id', $business->id)->get(),
            'invoices' => PlatformInvoice::where('business_id', $business->id)->latest('id')->limit(12)->get(['id', 'number', 'kind', 'status', 'issued_on', 'due_on', 'total', 'paid'])->map(fn ($i) => MoneyController::row($i)),
            'payments' => PlatformPayment::where('business_id', $business->id)->latest('id')->limit(12)->get(['id', 'method', 'amount', 'received_on', 'reference']),
            'notes' => BusinessNote::with('author:id,name')->where('business_id', $business->id)->latest('id')->limit(20)->get()->map(fn ($n) => ['id' => $n->id, 'note' => $n->note, 'by' => $n->author?->name, 'when' => $n->created_at->toDateString()]),
            'help' => HelpRequest::where('business_id', $business->id)->latest('id')->limit(5)->get(['id', 'message', 'status', 'created_at']),
            'visit' => ($v = SupportVisit::where('business_id', $business->id)->latest('id')->first()) ? ['status' => $v->isOpen() || $v->status !== 'allowed' ? $v->status : 'ended', 'until' => $v->expires_at?->toDateTimeString(), 'open' => $v->isOpen()] : null,
            'history' => PlatformAuditLog::where('business_id', $business->id)->latest('id')->limit(15)->get(['id', 'event', 'reason', 'created_at']),
            'backups' => collect(glob(config('tenancy.central_storage')."/businesses/{$business->id}/app/backups/*") ?: [])->sortDesc()->take(20)->map(fn ($f) => basename($f))->values(),
            'large' => [
                'server' => $business->server?->name, 'moved_from' => $business->moved_from['server'] ?? null,
                'addresses' => $business->domains()->orderBy('id')->get()->map(fn ($d) => ['id' => $d->id, 'domain' => $d->domain, 'main' => $d->is_primary, 'ours' => str_ends_with($d->domain, '.'.config('tenancy.base_domain'))]),
                'copy' => ($c = app(TestCopy::class)->of($business)) ? ['url' => $c->url(), 'at' => $c->copied_at?->toDateTimeString(), 'release' => $c->release] : null,
                'update_day' => $business->update_day, 'update_hour' => $business->update_hour,
                'percent' => $business->service_percent, 'answer_hours' => $business->service_answer_hours, 'since' => $business->service_since?->toDateString(),
            ],
            'waiting' => PlatformApproval::where('business_id', $business->id)->where('status', 'waiting')->count(),
            'plans' => $this->planChoices(), 'addons' => Addon::where('active', true)->get(['id', 'name', 'price_month']),
            'partners' => Partner::where('active', true)->get(['id', 'name']), 'features' => collect(config('features'))->map(fn ($f) => $f['label']), 'ruleNames' => collect(config('platform.rules'))->map(fn ($r) => $r['label']), 'limitNames' => config('platform.limits'),
        ]);
    }

    private function planChoices(): array
    {
        return Plan::where('active', true)->orderBy('position')->get()->map(fn (Plan $p) => ['id' => $p->id, 'name' => $p->name, 'price_month' => $p->current()?->price_month])->all();
    }

    public function store(Request $request, ProvisionBusiness $provision): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'slug' => ['required', 'string', 'max:60'], 'owner_name' => ['required', 'string', 'max:150'],
            'owner_email' => ['required', 'email', 'max:150'], 'phone' => ['nullable', 'string', 'max:40'], 'city' => ['nullable', 'string', 'max:100'],
            'country' => ['required', Rule::in(array_keys(config('countries.packs')))],
            'plan_id' => ['required', Rule::exists('central.plans', 'id')], 'reason' => ['required', 'string', 'max:500'],
        ]);
        $made = $provision->create($data);
        $this->subscriptions->start($made['business'], Plan::findOrFail($data['plan_id'])->current());
        $this->audit->record('business.created', $made['business']->id, $data['reason']);

        return redirect()->route('platform.console.businesses.show', $made['business'])->with('link', $made['link']);
    }

    // ── Actions ──────────────────────────────────────────────────────────

    /** @return array{0:Subscription,1:array} */
    private function action(Request $request, Business $business, string $event, array $rules = []): array
    {
        $data = $request->validate($rules + ['reason' => ['required', 'string', 'max:500']]);
        $sub = $this->subscriptions->for($business->id) ?? abort(422, 'This business has no plan yet.');
        $this->audit->record($event, $business->id, $data['reason'], ['status' => $sub->status, 'plan_version' => $sub->plan_version_id], collect($data)->except('reason')->all());

        return [$sub, $data];
    }

    private function done(string $message): RedirectResponse
    {
        return back()->with('success', $message);
    }

    public function plan(Request $request, Business $business): RedirectResponse
    {
        $rules = ['plan_id' => ['required', Rule::exists('central.plans', 'id')], 'period' => ['required', 'in:month,year']];
        if (! $this->subscriptions->for($business->id)) {
            $data = $request->validate($rules + ['reason' => ['required', 'string', 'max:500']]);
            $this->subscriptions->start($business, Plan::findOrFail($data['plan_id'])->current(), $data['period']);
            $this->audit->record('plan.started', $business->id, $data['reason'], null, $data);

            return $this->done('The plan has started with a trial.');
        }
        [$sub, $data] = $this->action($request, $business, 'plan.changed', $rules);
        $this->subscriptions->changePlan($sub, Plan::findOrFail($data['plan_id'])->current(), $data['period']);

        return $this->done('The plan was changed.');
    }

    public function extendTrial(Request $request, Business $business): RedirectResponse
    {
        [$sub, $data] = $this->action($request, $business, 'trial.extended', ['days' => ['required', 'integer', 'min:1', 'max:60']]);
        $this->subscriptions->extendTrial($sub, (int) $data['days']);

        return $this->done('The trial is longer now.');
    }

    public function pause(Request $request, Business $business): RedirectResponse
    {
        [$sub, $data] = $this->action($request, $business, 'business.paused');
        $this->subscriptions->pause($sub, $data['reason']);

        return $this->done('Paused. They can read and download, nothing else.');
    }

    public function resume(Request $request, Business $business): RedirectResponse
    {
        [$sub] = $this->action($request, $business, 'business.resumed');
        $this->subscriptions->resume($sub);

        return $this->done('Open again.');
    }

    public function close(Request $request, Business $business): RedirectResponse
    {
        [$sub, $data] = $this->action($request, $business, 'business.closing');
        $this->subscriptions->cancel($sub, $data['reason']);

        return $this->done('It closes at the end of what is paid.');
    }

    public function keep(Request $request, Business $business): RedirectResponse
    {
        [$sub] = $this->action($request, $business, 'business.kept');
        $this->subscriptions->keep($sub);

        return $this->done('It stays open.');
    }

    public function addon(Request $request, Business $business): RedirectResponse
    {
        [$sub, $data] = $this->action($request, $business, 'addon.given', ['addon_id' => ['required', Rule::exists('central.addons', 'id')], 'free_until' => ['nullable', 'date', 'after:today']]);
        $this->subscriptions->addAddon($sub, Addon::findOrFail($data['addon_id']), isset($data['free_until']) ? CarbonImmutable::parse($data['free_until']) : null);

        return $this->done('Added.');
    }

    public function discount(Request $request, Business $business): RedirectResponse
    {
        $most = Auth::guard('platform')->user()->role === 'owner' ? 100 : $this->rules->int('staff_discount_pct');
        [$sub, $data] = $this->action($request, $business, 'discount.given', ['percent' => ['required', 'numeric', 'min:0', "max:{$most}"], 'months' => ['required', 'integer', 'min:1', 'max:36']]);
        $this->subscriptions->giveDiscount($sub, (float) $data['percent'], (int) $data['months']);

        return $this->done('The discount counts from the next invoice.');
    }

    /** What each setting is at this shop and where the value comes from. Text the shop wrote itself stays with the shop. */
    public function settings(Business $business): Response
    {
        $rows = $business->within(fn () => array_map(fn (array $s) => [
            'key' => $s['key'], 'label' => $s['label'], 'group' => $s['group'], 'source' => $s['source'], 'limit' => $s['limit'],
            'value' => $s['type'] === 'string' && $s['source'] === 'business' ? null : (is_bool($s['value']) ? ($s['value'] ? 'Yes' : 'No') : (string) ($s['options'][$s['value']] ?? $s['value'])),
            'branches' => count(app(SettingsService::class)->branchValues($s['key'])),
        ], app(SettingsService::class)->all()));

        return Inertia::render('Businesses/Settings', ['business' => ['id' => $business->id, 'name' => $business->name], 'settings' => $rows]);
    }

    public function exception(Request $request, Business $business): RedirectResponse
    {
        $kinds = ['feature' => array_keys(config('features')), 'limit' => array_keys(config('platform.limits')), 'rule' => array_keys(config('platform.rules'))];
        [, $data] = $this->action($request, $business, 'exception.set', [
            'kind' => ['required', Rule::in(array_keys($kinds))], 'key' => ['required', Rule::in($kinds[$request->input('kind')] ?? [])],
            'value' => ['nullable', 'string', 'max:100'], 'until' => ['nullable', 'date'], 'remove' => ['boolean'],
        ]);
        $where = ['business_id' => $business->id, 'kind' => $data['kind'], 'key' => $data['key']];
        ($data['remove'] ?? false)
            ? BusinessException::where($where)->delete()
            : BusinessException::updateOrCreate($where, ['value' => $data['value'] ?? '', 'until' => $data['until'] ?? null, 'reason' => $data['reason']]);
        $this->subscriptions->refresh($this->subscriptions->for($business->id));

        return $this->done('Saved.');
    }

    public function note(Request $request, Business $business): RedirectResponse
    {
        BusinessNote::create($request->validate(['note' => ['required', 'string', 'max:2000']]) + ['business_id' => $business->id, 'platform_user_id' => Auth::guard('platform')->id()]);

        return $this->done('Noted.');
    }

    public function loginLink(Request $request, Business $business): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $token = $business->within(function () use ($business) {
            $owner = User::where('email', $business->contact_email)->where('status', 'active')->first();

            return $owner ? app(LoginLinkService::class)->create($owner, now()->addDay()) : null;
        });
        if (! $token) {
            return back()->with('error', 'The owner’s email in our register does not belong to an active login in the shop.');
        }
        $this->audit->record('owner.login_link', $business->id, $data['reason']);
        $url = $business->url("/welcome/{$token}");
        // It goes to the owner, never to our screen: we must not be able to sign in as them.
        Mail::raw("Hello {$business->contact_name},\n\nChoose a new password for {$business->name} here. The link works once, for one day:\n{$url}", fn ($m) => $m->to($business->contact_email)->subject('Your new sign-in link'));

        return $this->done("A new link was mailed to {$business->contact_email}.");
    }

    public function backup(Request $request, Business $business, BackupVault $vault): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $file = $vault->backup($business);
        $this->audit->record('business.backup', $business->id, $data['reason'], null, ['file' => basename($file)]);

        return $this->done('Backed up: '.basename($file));
    }

    // ── Large customers (docs/operations/large-setup.md) ─────────────────

    public function address(Request $request, Business $business, Addresses $addresses): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:190'], 'reason' => ['required', 'string', 'max:500']]);
        $domain = $addresses->add($business, $data['domain']);
        $this->audit->record('address.added', $business->id, $data['reason'], null, ['domain' => $domain->domain]);

        return $this->done("{$domain->domain} opens this shop now.");
    }

    public function addressChange(Request $request, Business $business, Addresses $addresses): RedirectResponse
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'what' => ['required', 'in:main,remove'], 'reason' => ['required', 'string', 'max:500']]);
        $domain = $business->domains()->findOrFail($data['id']);
        $data['what'] === 'main' ? $addresses->main($business, $domain) : $addresses->remove($business, $domain);
        $this->audit->record("address.{$data['what']}", $business->id, $data['reason'], null, ['domain' => $domain->domain]);

        return $this->done('Saved.');
    }

    public function testCopy(Request $request, Business $business, TestCopy $copies): RedirectResponse
    {
        $data = $request->validate(['remove' => ['boolean'], 'reason' => ['required', 'string', 'max:500']]);
        set_time_limit(0);
        if ($data['remove'] ?? false) {
            $copies->remove($business);
        } else {
            $copy = $copies->make($business);
        }
        $this->audit->record(isset($copy) ? 'test_copy.made' : 'test_copy.removed', $business->id, $data['reason']);

        return $this->done(isset($copy) ? "The test copy is ready: {$copy->url()}. People sign in there as they do in the shop." : 'The test copy is gone.');
    }

    /** Only the owner of our business may promise something. */
    public function service(Request $request, Business $business): RedirectResponse
    {
        $data = $request->validate(['update_day' => ['nullable', 'integer', 'between:1,7'], 'update_hour' => ['nullable', 'integer', 'between:0,23', 'required_with:update_day'],
            'service_percent' => ['nullable', 'numeric', 'between:90,99.99'], 'service_answer_hours' => ['nullable', 'integer', 'between:1,200'], 'reason' => ['required', 'string', 'max:500']]);
        $new = collect($data)->except('reason')->all() + ['update_day' => null, 'update_hour' => null, 'service_percent' => null, 'service_answer_hours' => null];
        $new['service_since'] = $new['service_percent'] === null ? null : ($business->service_since ?? today())->toDateString();
        $before = $business->only(array_keys($new));
        $business->update($new);
        $this->audit->record('service.agreed', $business->id, $data['reason'], $before, $new);

        return $this->done('Saved.');
    }

    public function serviceReport(Request $request, Business $business, AgreedService $service): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($business->service_percent !== null, 404);
        $month = CarbonImmutable::createFromFormat('!Y-m', $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m'));

        return $service->pdf($business, $month)->stream("service-{$month->format('Y-m')}.pdf");
    }

    public function askAccess(Request $request, Business $business, SupportService $support): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $support->ask($business, Auth::guard('platform')->user(), $data['reason']);
        $this->audit->record('support.asked', $business->id, $data['reason']);

        return $this->done('Asked. The owner sees it under Let SparesPro help.');
    }

    public function enter(Business $business, SupportService $support): \Symfony\Component\HttpFoundation\Response
    {
        $url = $support->door($business, Auth::guard('platform')->user());
        $this->audit->record('support.entered', $business->id);

        return Inertia::location($url);
    }
}
