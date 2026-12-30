<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\FixedAsset;
use App\Services\Assets;
use App\Services\BranchContext;
use App\Services\CashPlaces;
use App\Services\Departments;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Things we own (docs/modules/07-finance-accounts/7.14-finance-depth.md). */
class AssetController extends Controller
{
    use ListQuery;

    public function index(Request $request, Assets $assets, BranchContext $branches, CashPlaces $cash, Departments $departments, PricingService $pricing): Response
    {
        $gone = $request->query('show') === 'gone';
        $rows = $this->listApply(FixedAsset::seen()->with('branch:id,name', 'department:id,name', 'account:id,account_code', 'writtenOffMonths')->when($gone, fn ($q) => $q->whereNotNull('gone_on'), fn ($q) => $q->whereNull('gone_on')), $request,
            ['searchable' => ['asset_number', 'name', 'serial'], 'dateColumn' => 'bought_on', 'sortable' => ['asset_number' => 'asset_number', 'name' => 'name', 'bought_on' => 'bought_on', 'cost' => 'cost'], 'defaultSort' => ['bought_on' => 'desc', 'id' => 'desc']]);

        return Inertia::render('Finance/Assets', [
            'assets' => $rows->pages(25)->withQueryString()->through(fn (FixedAsset $a) => $a->only('id', 'asset_number', 'name', 'serial', 'department_id', 'months', 'gone_note', 'branch_id') + [
                'kind' => Assets::KINDS[$a->account->account_code] ?? '', 'branch' => $a->branch->name, 'department' => $a->department?->name, 'bought_on' => $a->bought_on->toDateString(), 'cost' => (float) $a->cost, 'off' => $a->writtenOff(), 'worth' => $a->worth(),
                'each_month' => $a->gone_on ? 0 : $assets->part($a, 1), 'months_done' => $a->writtenOffMonths->count(), 'gone_on' => $a->gone_on?->toDateString(), 'gone_for' => $a->gone_for === null ? null : (float) $a->gone_for,
            ]),
            'filters' => $this->listFilters($request, ['show']),
            'kinds' => Assets::KINDS, 'enteredAs' => Assets::ENTERED_AS, 'branches' => $branches->choices(), 'departments' => $departments->choices(), 'vatRate' => $pricing->vatRate(),
            'banks' => $cash->banksHere()->map(fn ($a) => ['id' => $a->id, 'label' => $a->label])->values(),
        ]);
    }

    public function store(Request $request, Assets $assets): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'serial' => ['nullable', 'string', 'max:80'], 'branch_id' => ['required', 'exists:branches,id'], 'department_id' => $this->department($request),
            'kind' => ['required', Rule::in(array_map(strval(...), array_keys(Assets::KINDS)))], 'bought_on' => ['required', 'date', 'before_or_equal:today'], 'cost' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'vat' => ['nullable', 'numeric', 'min:0', 'lt:cost'], 'worth_at_end' => ['nullable', 'numeric', 'min:0'], 'written_off_before' => ['nullable', 'numeric', 'min:0'], 'months' => ['required', 'integer', 'min:1', 'max:600'],
            'entered_as' => ['required', Rule::in(array_keys(Assets::ENTERED_AS))], 'bank_id' => ['nullable', 'integer'],
        ], ['months.required' => 'For how long will you use it?']);

        return $this->attempt(fn () => 'Saved as '.$assets->add($data, $request->user())->asset_number.'.');
    }

    public function update(Request $request, FixedAsset $asset): RedirectResponse
    {
        $asset->update($request->validate(['name' => ['required', 'string', 'max:150'], 'serial' => ['nullable', 'string', 'max:80'], 'department_id' => $this->department($request, $asset->branch_id)]));

        return back()->with('success', 'Saved.');
    }

    public function gone(Request $request, FixedAsset $asset, Assets $assets): RedirectResponse
    {
        $data = $request->validate(['gone_on' => ['required', 'date'], 'gone_for' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'vat' => ['nullable', 'numeric', 'min:0'], 'bank_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:200']]);

        return $this->attempt(function () use ($assets, $asset, $data, $request) {
            $assets->gone($asset, $data['gone_on'], (float) ($data['gone_for'] ?? 0), (float) ($data['vat'] ?? 0), $data['bank_id'] ?? null, $data['note'] ?? null, $request->user());

            return "{$asset->name} is taken off the list.";
        });
    }

    private function department(Request $request, ?int $branch = null): array
    {
        return ['nullable', Rule::exists(Department::class, 'id')->where('branch_id', $branch ?? $request->integer('branch_id'))];
    }

    private function attempt(callable $do): RedirectResponse
    {
        try {
            return back()->with('success', $do());
        } catch (DomainException $e) {
            return back()->withErrors([$e->field ?? 'form' => $e->userMessage()]);
        }
    }
}
