<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Support\BrandFiles;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index()
    {
        $company = Company::with('head')->first();
        $employees = Employee::where('status', 'active')->orderBy('first_name')->get();

        return Inertia::render('Admin/Company/Index', [
            'company' => $company ? $company->toArray() + ['logo_url' => BrandFiles::url($company->logo)] : null,
            'employees' => $employees,
            'countries' => array_column(config('countries.packs'), 'name'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'trading_name' => 'nullable|string|max:255',
            'registration_number' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:100',
            'vat_number' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'website' => 'nullable|url|max:255',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'currency' => 'nullable|string|max:10',
            'bank_name' => 'nullable|string|max:100',
            'bank_branch_code' => 'nullable|string|max:20',
            'bank_account_name' => 'nullable|string|max:100',
            'bank_account_number' => 'nullable|string|max:30',
            'head_id' => 'nullable|exists:employees,id',
        ]);

        $company = Company::first();

        if ($company) {
            $company->update($validated);
            $message = 'Company details updated successfully.';
        } else {
            Company::create($validated);
            $message = 'Company details created successfully.';
        }

        return redirect()->back()->with('success', $message);
    }

    public function uploadLogo(Request $request)
    {
        $request->validate([
            'logo' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $company = Company::first();

        if (! $company) {
            return redirect()->back()->with('error', 'Please create company details first.');
        }

        if ($request->hasFile('logo')) {
            $old = $company->logo;
            $company->update(['logo' => BrandFiles::store($request->file('logo'))]);
            BrandFiles::delete($old);
        }

        return redirect()->back()->with('success', 'Company logo updated successfully.');
    }

    /** The logo of this business. Public: the sign-in page shows it. */
    public function logo()
    {
        $path = BrandFiles::path(Company::query()->value('logo'));
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
