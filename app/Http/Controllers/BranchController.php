<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\PriceList;
use App\Models\Setting;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\BranchService;
use App\Services\Companies;
use App\Services\FeatureService;
use App\Services\HeadOffice;
use App\Services\EntitlementService;
use App\Services\LimitService;
use App\Services\ReportService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function __construct(private readonly BranchService $service) {}

    public function index(): Response
    {
        $names = app(Companies::class)->many() ? app(Companies::class)->all()->pluck('name', 'id') : [];

        return Inertia::render('Admin/Branches/Index', [
            'branches' => Branch::orderByRaw("status = 'active' desc")->orderByDesc('is_main_branch')->orderBy('name')->get()->map(fn (Branch $b) => [
                'id' => $b->id, 'name' => $b->name, 'code' => $b->code, 'city' => $b->city, 'phone' => $b->phone, 'main' => $b->is_main_branch, 'company' => $names[$b->company_id] ?? null, 'open' => $b->status === 'active',
                'people' => User::active()->where('is_support', false)->whereHas('branches', fn ($q) => $q->where('branches.id', $b->id))->count(),
                'workshop' => app(FeatureService::class)->enabled('workshop', $b),
            ]),
            'room' => $this->room(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Branches/Create', [
            'room' => $this->room(),
            'companyList' => $this->companyList(),
            'copy' => Branch::where('status', 'active')->orderByDesc('is_main_branch')->orderBy('name')->get(['id', 'name']),
            'people' => User::active()->where('is_support', false)->with('roles')->orderBy('name')->get()->reject(fn (User $u) => app(BranchContext::class)->mayAll($u))->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->roles->map->label()->join(', ')])->values(),
            'can_workshop' => app(EntitlementService::class)->allows('workshop'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate([
            'company_id' => ['nullable', Rule::in($this->companyList()->pluck('id'))],
            'does' => ['required', 'in:spares,workshop,both,store'], 'copy_from' => ['nullable', 'exists:branches,id'], 'people' => ['array'], 'people.*' => ['exists:auth_users,id'],
        ]);
        $branch = $this->service->open($data, $request->user());

        return redirect()->route('admin.branches.show', $branch)->with('success', "{$branch->name} is open. Choose it at the top of the screen to work there.");
    }

    public function show(Branch $branch, ReportService $reports): Response
    {
        $settings = app(SettingsService::class)->registry();

        return Inertia::render('Admin/Branches/Show', [
            'branch' => $branch->only('id', 'name', 'code', 'address', 'city', 'phone', 'email', 'bank_name', 'bank_branch_code', 'bank_account_name', 'bank_account_number') + ['main' => $branch->is_main_branch, 'open' => $branch->status === 'active',
                'supplied_by_id' => $branch->supplied_by_id, 'price_list_id' => $branch->price_list_id, 'royalty_pct' => $branch->royalty_pct],
            'office' => ['depot' => app(FeatureService::class)->enabled('stock.depot'), 'franchise' => app(FeatureService::class)->enabled('business.franchise'), 'stores' => Branch::where('status', 'active')->whereKeyNot($branch->id)->orderBy('name')->get(['id', 'name']), 'lists' => PriceList::active()->where('is_default', false)->orderBy('name')->get(['id', 'name'])],
            'people' => User::active()->where('is_support', false)->with('roles')->whereHas('branches', fn ($q) => $q->where('branches.id', $branch->id))->orderBy('name')->get()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->roles->map->label()->join(', ')]),
            'different' => Setting::where('branch_id', $branch->id)->pluck('key')->map(fn ($k) => $settings[$k]['label'] ?? null)->filter()->values(),
            'figures' => ['month' => $reports->netSales(today()->startOfMonth()->toDateString(), today()->toDateString(), $branch->id), 'parts' => StockLevel::where('branch_id', $branch->id)->where('qty_on_hand', '>', 0)->count(),
                'stock_value' => round((float) StockLevel::where('branch_id', $branch->id)->selectRaw('SUM(qty_on_hand * average_cost) as v')->value('v'), 2)],
            'unfinished' => $this->service->unfinished($branch),
            'only' => Branch::where('status', 'active')->count() < 2,
        ]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $branch->update($this->validated($request, $branch) + $request->validate([
            'supplied_by_id' => ['nullable', Rule::exists('branches', 'id')->where('status', 'active'), fn ($a, $value, $fail) => app(HeadOffice::class)->maySupply($branch, (int) $value) ?: $fail('That branch gets its stock from this one.')],
            'price_list_id' => ['nullable', Rule::exists('price_lists', 'id')->where('is_active', true)], 'royalty_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'], 'bank_branch_code' => ['nullable', 'string', 'max:20'], 'bank_account_name' => ['nullable', 'string', 'max:100'], 'bank_account_number' => ['nullable', 'string', 'max:50'],
        ]));

        return back()->with('success', "{$branch->name} was saved.");
    }

    public function toggleStatus(Branch $branch): RedirectResponse
    {
        $open = $branch->status === 'active';
        $open ? $this->service->close($branch) : $this->service->reopen($branch);

        return back()->with('success', $open ? "{$branch->name} is closed. Its history stays." : "{$branch->name} is open again.");
    }

    public function makeMain(Branch $branch): RedirectResponse
    {
        abort_unless($branch->status === 'active', 422);
        $this->service->makeMain($branch);

        return back()->with('success', "{$branch->name} is now the main branch.");
    }

    /** The companies this person may open a branch for; empty when there is one. */
    private function companyList(): Collection
    {
        return ! app(Companies::class)->many() ? collect() : app(Companies::class)->all()->whereIn('id', app(BranchContext::class)->myCompanies())->values()->map->only('id', 'name');
    }

    /** @return array{used:int,limit:?int} */
    private function room(): array
    {
        return ['used' => app(LimitService::class)->used('branches'), 'limit' => app(EntitlementService::class)->limit('branches')];
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('branches')->ignore($branch)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('branches')->ignore($branch)],
            'address' => ['nullable', 'string', 'max:255'], 'city' => ['nullable', 'string', 'max:100'], 'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:150'],
        ], ['name.unique' => 'You already have a branch with this name.']);
    }
}
