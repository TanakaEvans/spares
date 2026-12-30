<?php

namespace App\Http\Controllers\MyBusiness;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\GlYear;
use App\Services\BranchContext;
use App\Services\Companies;
use App\Services\CompanyService;
use App\Support\BrandFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The companies of one owner (docs/modules/10-system-administration/10.14-companies.md). */
class CompaniesController extends Controller
{
    private const FIELDS = ['name', 'trading_name', 'short_code', 'registration_number', 'tax_number', 'vat_number', 'phone', 'email', 'address', 'city', 'postal_code', 'bank_name', 'bank_branch_code', 'bank_account_name', 'bank_account_number'];

    public function __construct(private readonly Companies $companies, private readonly CompanyService $service, private readonly BranchContext $context) {}

    public function index(): Response
    {
        $mine = $this->context->myCompanies();

        return Inertia::render('MyBusiness/Companies/Index', [
            'companyList' => $this->companies->all()->whereIn('id', $mine)->map(fn (Company $c) => ['id' => $c->id, 'name' => $c->name, 'trading_name' => $c->trading_name, 'code' => $c->short_code, 'vat_number' => $c->vat_number,
                'branches' => Branch::whereIn('id', $this->companies->branches($c->id))->where('status', 'active')->orderBy('name')->get(['id', 'name'])])->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('MyBusiness/Companies/Form', ['one' => null, 'yearStarts' => (int) (GlYear::ofCompany($this->companies->first()->id)->orderBy('start_date')->value('start_date')?->month ?? 3)]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $request->filled('short_code') && $request->filled('name')) {
            $request->merge(['short_code' => $this->service->code($request->input('name'))]);
        }
        $company = $this->service->add($this->validated($request) + $request->validate(['year_starts' => ['required', 'integer', 'between:1,12']]));

        return redirect()->route('admin.companies.show', $company)->with('success', "{$company->name} is added. Now open its first branch.");
    }

    public function show(Company $company): Response
    {
        $this->mine($company);

        return Inertia::render('MyBusiness/Companies/Form', [
            'one' => ['id' => $company->id, 'first' => $this->companies->isFirst($company->id), 'logo_url' => $company->logo ? BrandFiles::url($company->logo) : null] + $company->only(self::FIELDS),
            'branchList' => Branch::whereIn('id', $this->companies->branches($company->id))->orderBy('name')->get(['id', 'name', 'status']),
        ]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->mine($company);
        $data = $this->validated($request, $company);
        unset($data['short_code']); // it is in front of the numbers of papers that were already given out
        $this->service->change($company, $data);

        return back()->with('success', 'Saved. New papers show it.');
    }

    public function logo(Request $request, Company $company): RedirectResponse
    {
        $this->mine($company);
        $request->validate(['logo' => ['required', 'image', 'mimes:jpeg,png,jpg,gif', 'max:2048']]);
        $old = $company->logo;
        $company->update(['logo' => BrandFiles::store($request->file('logo'))]);
        BrandFiles::delete($old);

        return back()->with('success', 'Logo saved.');
    }

    private function mine(Company $company): void
    {
        abort_unless($this->context->myCompanies()->contains($company->id), 403);
    }

    private function validated(Request $request, ?Company $company = null): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];

        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('companies')->ignore($company)], 'trading_name' => $text(150),
            'short_code' => [$company ? 'nullable' : 'required', 'string', 'max:5', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('companies')->ignore($company)],
            'registration_number' => $text(100), 'tax_number' => $text(100), 'vat_number' => $text(30), 'phone' => $text(50), 'email' => ['nullable', 'email', 'max:150'], 'address' => $text(255), 'city' => $text(100), 'postal_code' => $text(20),
            'bank_name' => $text(100), 'bank_branch_code' => $text(20), 'bank_account_name' => $text(100), 'bank_account_number' => $text(30),
        ], ['name.unique' => 'You already have a company with this name.', 'short_code.unique' => 'Another company has this code.', 'short_code.regex' => 'Only letters and numbers.']);
    }
}
