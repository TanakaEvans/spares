<?php

namespace App\Http\Controllers\MyBusiness;

use App\Fiscal\Models\FiscalDevice;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\CountryService;
use App\Services\FeatureService;
use App\Services\PartTax;
use App\Services\PricingService;
use Inertia\Inertia;
use Inertia\Response;

/** The tax of this shop on one page: registered or not, numbers, today's rate and what is coming. */
class TaxController extends Controller
{
    public function show(CountryService $country, FeatureService $features, PricingService $pricing, PartTax $tax): Response
    {
        $company = Company::first();
        $rates = collect($country->changes('tax.vat_rate_default'));
        $today = today()->toDateString();
        $registered = $features->enabled('money.vat');

        return Inertia::render('MyBusiness/Tax', [
            'registered' => $registered,
            'country' => $country->fact('name'),
            'office' => $country->fact('tax_office'),
            'rate' => $registered ? $pricing->vatRate() : null,
            'since' => $rates->last(fn ($r) => $r['from'] <= $today)['from'] ?? null,
            'next' => $rates->first(fn ($r) => $r['from'] > $today),
            'numbers' => [
                ['label' => $country->fact('tax_number_label', 'Tax number'), 'value' => $company?->tax_number],
                ['label' => $country->fact('vat_number_label', 'VAT number'), 'value' => $company?->vat_number],
            ],
            'without_code' => $tax->withoutCode()->where('is_active', true)->count(),
            'fiscal' => $country->fact('fiscal') !== null ? ['on' => $features->enabled('money.fiscal'), 'branches' => FiscalDevice::whereNotNull('starts_on')->count()] : null,
        ]);
    }
}
