<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Platform\Models\Addon;
use App\Platform\Models\DiscountCode;
use App\Platform\Models\Plan;
use App\Platform\Models\Subscription;
use App\Platform\Services\PlatformAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What we sell. Publishing makes a new version; customers keep theirs until we move them. */
class PlanController extends Controller
{
    public function __construct(private readonly PlatformAudit $audit) {}

    public function index(): Response
    {
        $on = Subscription::where('status', '!=', 'closed')->selectRaw('plan_version_id, count(*) as n')->groupBy('plan_version_id')->pluck('n', 'plan_version_id');

        return Inertia::render('Plans', [
            'plans' => Plan::with('versions')->orderBy('position')->get()->map(fn (Plan $p) => $p->only('id', 'key', 'name', 'description', 'public', 'active') + [
                'current' => $p->versions->first(), 'versions' => $p->versions->map(fn ($v) => ['version' => $v->version, 'price' => $v->price_month, 'customers' => $on[$v->id] ?? 0, 'since' => $v->created_at->toDateString()]),
            ]),
            'addons' => Addon::orderBy('name')->get(), 'codes' => DiscountCode::latest('id')->get(),
            'features' => collect(config('features'))->map(fn ($f) => ['label' => $f['label'], 'group' => $f['group']]), 'limitNames' => config('platform.limits'),
        ]);
    }

    public function publish(Request $request, ?Plan $plan = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:255'], 'public' => ['boolean'], 'active' => ['boolean'],
            'price_month' => ['required', 'numeric', 'min:0'], 'price_year' => ['required', 'numeric', 'min:0'], 'price_branch' => ['required', 'numeric', 'min:0'], 'price_user' => ['required', 'numeric', 'min:0'],
            'included_branches' => ['required', 'integer', 'min:1'], 'included_users' => ['required', 'integer', 'min:1'], 'trial_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'features' => ['required', 'array'], 'features.*' => ['in:on,addon,no'], 'limits' => ['array'], 'limits.*' => ['nullable', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500'],
        ]);
        $plan ??= Plan::create(['key' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'name' => $data['name'], 'position' => Plan::max('position') + 1]);
        $plan->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'public' => $data['public'] ?? false, 'active' => $data['active'] ?? true]);
        $before = $plan->current();
        $fields = collect($data)->only('price_month', 'price_year', 'price_branch', 'price_user', 'included_branches', 'included_users', 'trial_days')->all() + [
            'features' => array_intersect_key($data['features'], config('features')),
            'limits' => collect(array_keys(config('platform.limits')))->mapWithKeys(fn ($k) => [$k => isset($data['limits'][$k]) ? (int) $data['limits'][$k] : null])->all(),
        ];
        $same = $before && collect($fields)->every(fn ($v, $k) => $before->{$k} == $v);
        if (! $same) {
            $plan->versions()->create($fields + ['version' => ($before->version ?? 0) + 1, 'rules' => $before?->rules]);
        }
        $this->audit->record('plan.published', null, $data['reason'], $before?->toArray(), $fields + ['plan' => $plan->name]);

        return back()->with('success', $same ? 'Saved. The price and contents did not change.' : 'Published. New customers get this; existing customers keep what they have.');
    }

    public function addon(Request $request, ?Addon $addon = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:255'], 'price_month' => ['required', 'numeric', 'min:0'],
            'features' => ['array'], 'features.*' => [Rule::in(array_keys(config('features')))], 'limits' => ['array'], 'limits.*' => ['nullable', 'integer', 'min:0'], 'active' => ['boolean'], 'reason' => ['required', 'string', 'max:500']]);
        $fields = collect($data)->except('reason')->all() + ['features' => [], 'active' => true];
        $fields['limits'] = array_filter($data['limits'] ?? []);
        $addon ? $addon->update($fields) : Addon::create($fields + ['key' => Str::slug($data['name']).'-'.Str::lower(Str::random(4))]);
        $this->audit->record('addon.saved', null, $data['reason'], null, $fields);

        return back()->with('success', 'Saved. Customers who have it already keep their price.');
    }

    public function code(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'alpha_dash', 'max:30'], 'percent' => ['required', 'numeric', 'min:1', 'max:100'], 'months' => ['required', 'integer', 'min:1', 'max:36'],
            'max_uses' => ['nullable', 'integer', 'min:1'], 'expires_on' => ['nullable', 'date'], 'reason' => ['required', 'string', 'max:500']]);
        $data['code'] = strtoupper($data['code']);
        if (DiscountCode::where('code', $data['code'])->exists()) {
            return back()->withErrors(['code' => 'That code exists.']);
        }
        DiscountCode::create(collect($data)->except('reason')->all());
        $this->audit->record('code.created', null, $data['reason'], null, $data);

        return back()->with('success', 'The code works now.');
    }
}
