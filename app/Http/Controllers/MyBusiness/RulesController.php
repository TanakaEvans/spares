<?php

namespace App\Http\Controllers\MyBusiness;

use App\Http\Controllers\Controller;
use App\Models\ApprovalStep;
use App\Models\Branch;
use App\Models\Role;
use App\Services\ApprovalSteps;
use App\Services\BusinessRules;
use App\Services\FeatureService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The owner's rules, one sentence each. The values are ordinary settings, so every change is recorded. */
class RulesController extends Controller
{
    public function __construct(private readonly SettingsService $settings, private readonly BusinessRules $rules) {}

    public function show(Request $request): Response
    {
        $branch = $request->integer('branch') ? Branch::findOrFail($request->integer('branch')) : null;
        $registry = $this->settings->registry();
        $roles = Role::orderBy('name')->get();
        $withSteps = app(FeatureService::class)->enabled('business.approvals');
        $people = app(ApprovalSteps::class);
        $steps = $withSteps ? ApprovalStep::with('role', 'user:id,name', 'branch:id,name')->when($branch, fn ($q) => $q->where('branch_id', $branch->id), fn ($q) => $q->whereNull('branch_id'))->orderBy('above')->get() : collect();

        return Inertia::render('MyBusiness/Rules', [
            'branch' => $branch?->only('id', 'name'),
            'branches' => Branch::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'rules' => collect(config('business_rules'))->map(function (array $r, string $key) use ($branch, $registry, $roles, $steps, $withSteps) {
                $own = fn (string $setting) => $branch && array_key_exists($branch->id, $this->settings->branchValues($setting));

                return ['key' => $key, 'group' => $r['group'], 'sentence' => $r['sentence'], 'type' => isset($r['value']) ? $registry[$r['value']]['type'] : null,
                    'value' => isset($r['value']) ? $this->rules->limit($key, $branch) : null, 'on' => $this->rules->isOn($key, $branch), 'can_switch' => isset($r['on']),
                    'per_branch' => $registry[$r['value'] ?? $r['on']]['per_branch'], 'own' => (isset($r['value']) && $own($r['value'])) || (isset($r['on']) && $registry[$r['on']]['per_branch'] && $own($r['on'])),
                    'who' => isset($r['approve']) ? $roles->filter(fn (Role $role) => $role->isSuperuser() || $role->hasRouteAccess($r['approve']))->map->label()->values() : null,
                    'steps' => $withSteps && isset($r['approve']) && ($r['steps'] ?? true) ? $steps->where('rule', $key)->values()->map(fn (ApprovalStep $s) => ['id' => $s->id, 'above' => (float) $s->above, 'who' => $s->who(), 'branch' => $s->branch?->name]) : null];
            })->values(),
            'who' => $withSteps ? $roles->map(fn (Role $role) => ['id' => "r{$role->id}", 'name' => $role->label()])->concat($people->people()->map(fn ($u) => ['id' => "u{$u->id}", 'name' => $u->name]))->values() : [],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = config('business_rules');
        $data = $request->validate(['branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'key' => ['required', 'in:'.implode(',', array_keys($rules))], 'value' => ['nullable', 'numeric'], 'on' => ['required', 'boolean'], 'same' => ['sometimes', 'boolean']]);
        $rule = $rules[$data['key']];
        $registry = $this->settings->registry();
        $branch = $data['branch_id'] ?? null;
        abort_if($branch && ! $registry[$rule['value'] ?? $rule['on']]['per_branch'], 422);

        if ($branch && ($data['same'] ?? false)) {
            foreach (array_filter([$rule['value'] ?? null, $rule['on'] ?? null]) as $setting) {
                if ($registry[$setting]['per_branch']) {
                    $this->settings->revertToGlobal($setting, $branch);
                }
            }

            return back()->with('success', 'This branch follows the whole business again.');
        }
        if (isset($rule['value'])) {
            $request->validate(['value' => ['required', ...$registry[$rule['value']]['rules']]]);
            $this->settings->set($rule['value'], $data['value'], $branch, $request->user()->id);
        }
        if (isset($rule['on']) && (! $branch || $registry[$rule['on']]['per_branch'])) {
            $this->settings->set($rule['on'], (bool) $data['on'], $branch, $request->user()->id);
        }

        return back()->with('success', 'Rule saved. It works from now on.');
    }
}
