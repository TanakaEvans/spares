<?php

namespace App\Platform\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Platform\Models\Addon;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\Subscription;
use App\Platform\Services\BillingService;
use App\Platform\Services\PlatformAudit;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\SubscriptionService;
use App\Platform\Services\UsageService;
use App\Services\FeatureService;
use App\Services\LimitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What the shop pays us. Only the owner opens this; changes are the owner's own, so they need no reason. */
class MyPlanController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions, private readonly PlatformAudit $audit) {}

    private function mine(): Subscription
    {
        return $this->subscriptions->for(tenant()->getTenantKey()) ?? abort(404);
    }

    public function show(Request $request, PlatformRules $rules, LimitService $limits, UsageService $usage): Response
    {
        $sub = $this->subscriptions->for(tenant()->getTenantKey());
        if (! $sub) {
            return Inertia::render('MyBusiness/Plan', ['private' => true]);
        }
        $usage->people(tenant()); // the price counts branches and people as they are now
        $choice = null;
        if ($request->filled('plan')) {
            $data = $request->validate(['plan' => [Rule::exists('central.plans', 'id')->where('active', true)->where('public', true)], 'period' => ['in:month,year']]);
            $to = Plan::findOrFail($data['plan'])->current();
            $choice = ['plan_id' => $to->plan_id, 'name' => $to->plan->name, 'period' => $data['period'] ?? 'month', 'problem' => $this->subscriptions->problem($sub, $to),
                'lost' => collect(app(FeatureService::class)->on())->filter(fn ($k) => ($to->features[$k] ?? 'on') !== 'on')->map(fn ($k) => config('features')[$k]['label'])->values()] + $this->subscriptions->preview($sub, $to, $data['period'] ?? 'month');
        }

        return Inertia::render('MyBusiness/Plan', [
            'priceSign' => $rules->detail('currency'),
            'plan' => ['name' => $sub->planVersion->plan->name, 'id' => $sub->planVersion->plan_id, 'period' => $sub->period, 'status' => $this->subscriptions->statusOn($sub), 'lines' => $this->subscriptions->lines($sub), 'price' => $this->subscriptions->price($sub),
                'trial_ends_on' => $sub->period_starts_on ? null : $sub->trial_ends_on->toDateString(), 'paid_until' => $sub->period_ends_on?->toDateString(), 'next' => $sub->nextPlanVersion?->plan->name, 'next_on' => $sub->nextStart()->toDateString(),
                'cancel_on' => $sub->cancel_on?->toDateString(), 'discount_pct' => $this->subscriptions->discount($sub, 100), 'credit' => $sub->credit],
            'limits' => collect(['branches', 'users'])->map(fn ($k) => ['label' => config("platform.limits.{$k}"), 'used' => $limits->used($k), 'limit' => $this->subscriptions->limit($sub, $k)]),
            'plans' => Plan::where('public', true)->where('active', true)->orderBy('position')->get()->filter(fn ($p) => $p->current())->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'description' => $p->description,
                'month' => $this->subscriptions->price($sub, $p->current(), 'month'), 'year' => $this->subscriptions->price($sub, $p->current(), 'year'), 'branches' => $p->current()->limits['branches'] ?? null, 'users' => $p->current()->limits['users'] ?? null])->values(),
            'choice' => $choice,
            'addons' => Addon::where('active', true)->orderBy('name')->get()->map(function ($a) use ($sub) {
                $item = $sub->items->firstWhere('addon_id', $a->id);
                $included = $a->features !== [] && collect($a->features)->every(fn ($k) => ($sub->planVersion->features[$k] ?? 'on') === 'on');

                return ['id' => $a->id, 'item' => $item?->id, 'name' => $a->name, 'description' => $a->description, 'price' => $item->price_month ?? $a->price_month, 'have' => $item !== null && ! $item->ends_on?->lt(today()), 'ends_on' => $item?->ends_on?->toDateString(), 'free_until' => $item?->free_until?->toDateString(), 'included' => $included, 'can' => $this->subscriptions->canBuy($sub, $a)];
            })->filter(fn ($a) => $a['have'] || ($a['can'] && ! $a['included']))->values(),
            'invoices' => PlatformInvoice::where('business_id', $sub->business_id)->latest('id')->limit(24)->get()->map(fn ($i) => ['id' => $i->id, 'number' => $i->number, 'kind' => $i->kind, 'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on->toDateString(), 'total' => $i->total, 'owing' => $i->owing(), 'status' => $i->status === 'open' && $i->due_on->lt(today()) ? 'overdue' : $i->status]),
            'bank' => $rules->detail('bank_account') === '' ? null : collect(['bank_name', 'bank_account_name', 'bank_account', 'bank_branch'])->mapWithKeys(fn ($k) => [$k => $rules->detail($k)])->all() + ['reference' => BillingService::reference($sub->business_id)],
            'contact' => trim($rules->detail('company_phone').' '.$rules->detail('company_email')),
            'keep_days' => $rules->int('keep_data_days', $sub),
        ]);
    }

    private function changed(Request $request, string $event, ?array $what = null): void
    {
        $this->audit->record($event, tenant()->getTenantKey(), 'By the owner: '.$request->user()->name, null, $what);
    }

    public function change(Request $request): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', Rule::exists('central.plans', 'id')->where('active', true)->where('public', true)], 'period' => ['required', 'in:month,year']]);
        $this->subscriptions->changePlan($this->mine(), Plan::findOrFail($data['plan_id'])->current(), $data['period']);
        $this->changed($request, 'plan.changed', $data);

        return redirect()->route('my-business.plan')->with('success', 'Your plan was changed.');
    }

    public function addAddon(Request $request): RedirectResponse
    {
        $data = $request->validate(['addon_id' => ['required', Rule::exists('central.addons', 'id')->where('active', true)]]);
        $this->subscriptions->addAddon($this->mine(), Addon::findOrFail($data['addon_id']));
        $this->changed($request, 'addon.added', $data);

        return back()->with('success', 'Added. You can use it now.');
    }

    public function removeAddon(Request $request, int $item): RedirectResponse
    {
        $this->subscriptions->removeAddon($this->mine(), $item);
        $this->changed($request, 'addon.removed', ['item' => $item]);

        return back()->with('success', 'It stops at the end of what you have paid for.');
    }

    public function code(Request $request): RedirectResponse
    {
        $this->subscriptions->useCode($this->mine(), $request->validate(['code' => ['required', 'string', 'max:30']])['code']);
        $this->changed($request, 'code.used');

        return back()->with('success', 'The discount counts from your next invoice.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->subscriptions->cancel($this->mine(), $data['reason'] ?? 'No reason given');
        $this->changed($request, 'business.closing', $data);

        return back()->with('success', 'Your shop stays open until the end of what you have paid for.');
    }

    public function keep(Request $request): RedirectResponse
    {
        $this->subscriptions->keep($this->mine());
        $this->changed($request, 'business.kept');

        return back()->with('success', 'Good to have you. Everything goes on as before.');
    }

    public function invoice(int $invoice, BillingService $billing): \Symfony\Component\HttpFoundation\Response
    {
        $invoice = PlatformInvoice::where('business_id', tenant()->getTenantKey())->findOrFail($invoice);

        return $billing->pdf($invoice)->stream("{$invoice->number}.pdf");
    }
}
