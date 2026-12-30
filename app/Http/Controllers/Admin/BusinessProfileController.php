<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\EntitlementService;
use App\Services\FeatureService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** "What we do": the type of business and its switches. */
class BusinessProfileController extends Controller
{
    public function __construct(private readonly FeatureService $features, private readonly SettingsService $settings) {}

    public function index(Request $request, EntitlementService $plan): Response
    {
        $branch = $request->integer('branch') ? Branch::findOrFail($request->integer('branch')) : null;

        return Inertia::render('Admin/BusinessProfile/Index', [
            'type' => $this->features->type(),
            'branch' => $branch?->only('id', 'name'),
            'branches' => Branch::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'switches' => collect(config('features'))
                ->filter(fn (array $f) => (! $branch || ($f['per_branch'] ?? false)) && $this->features->offered($f))
                ->map(fn (array $f, string $key) => [
                    'key' => $key, 'label' => $f['label'], 'group' => $f['group'], 'help' => $f['help'] ?? null,
                    'requires' => $f['requires'] ?? [],
                    'in_plan' => $plan->allows($key),
                    'on' => $this->features->chosen($key, $branch),
                    'defaults' => collect(FeatureService::TYPES)->mapWithKeys(fn ($t) => [$t => $this->features->default($key, $t)]),
                ])->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'type' => ['required', Rule::in(FeatureService::TYPES)],
            'on' => ['present', 'array'],
            'on.*' => ['string', Rule::in(array_keys(config('features')))],
        ]);
        $branchId = $data['branch_id'] ?? null;
        $type = $branchId ? $this->features->type() : $data['type'];

        $changes = [];
        foreach (config('features') as $key => $feature) {
            if ($branchId && ! ($feature['per_branch'] ?? false)) {
                continue;
            }
            $want = in_array($key, $data['on'], true);
            if (! $want && $this->features->chosen($key, $branchId) && ($open = $this->features->unfinished($key, $branchId))) {
                throw ValidationException::withMessages(["on.{$key}" => 'Finish these first: '.implode(', ', array_column($open, 'label')).'.']);
            }
            $changes[$key] = $want;
        }

        DB::transaction(function () use ($changes, $type, $branchId, $request) {
            $user = $request->user()->id;
            if ($type !== $this->features->type()) {
                $this->settings->set('business.type', $type, null, $user);
            }
            foreach ($changes as $key => $want) {
                // Only a choice that differs is kept, so the rest follow the type of business.
                $usual = $branchId ? $this->features->chosen($key) : $this->features->default($key, $type);
                $value = $want === $usual ? null : $want;
                if ($branchId && $value === null) {
                    $this->settings->revertToGlobal("feature.{$key}", $branchId);
                } elseif ($this->settings->get("feature.{$key}", $branchId) !== $value || $branchId) {
                    $this->settings->set("feature.{$key}", $value, $branchId, $user);
                }
            }
        });

        return back()->with('success', 'Saved. The menus now show only what you use.');
    }
}
