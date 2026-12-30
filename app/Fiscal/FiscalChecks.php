<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalDevice;
use App\Models\Company;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Till;
use App\Services\CountryService;
use App\Services\FeatureService;
use App\Services\PartTax;
use App\Services\PricingService;
use App\Services\SettingsService;

/**
 * "Ready to sell?": our details beside those of the tax office. What is `must`
 * would make it refuse sales, so no first day can be chosen before it is right.
 */
class FiscalChecks
{
    public function __construct(private readonly FeatureService $features, private readonly PricingService $pricing, private readonly PartTax $tax,
        private readonly SettingsService $settings, private readonly CountryService $country) {}

    /** @return list<array{ok:bool, must:bool, label:string, words:?string, route:?string, params:array, action:?string}> */
    public function of(FiscalDevice $device): array
    {
        $config = $device->config;
        $office = $this->country->fact('tax_office', 'the tax office', $device->country);
        if (! $config) {
            return [$this->row(false, true, "Settings from {$office}", 'They have not arrived yet. Press "Try again".')];
        }
        $company = Company::first();
        $digits = fn (?string $v) => preg_replace('/\D/', '', (string) $v);
        [$tin, $vat] = [$config['taxPayerTIN'] ?? '', $config['vatNumber'] ?? ''];
        $charges = $this->features->enabled('money.vat');

        $rows = [
            $this->row($digits($company?->tax_number) === $digits($tin), false, $this->country->fact('tax_number_label', 'Tax number', $device->country), "{$office} has {$tin}, Company details has ".($company?->tax_number ?: 'nothing').'.', 'admin.company.index', 'Company details'),
            $this->row(($vat !== '') === $charges, true, 'Registered for VAT', $vat !== '' ? "{$office} says you are registered, but VAT is switched off here." : "{$office} has no VAT number for you, but VAT is switched on here.", 'admin.business-profile.index', 'What we do'),
        ];
        if ($vat !== '' && $charges) {
            $rows[] = $this->row($digits($company?->vat_number) === $digits($vat), false, 'VAT number', "{$office} has {$vat}, Company details has ".($company?->vat_number ?: 'nothing').'.', 'admin.company.index', 'Company details');
            foreach ($this->percents() as $name => $percent) {
                $rows[] = $this->row($this->allowed($config, $percent), true, $name, "{$office} does not allow this rate for you today. Ask us for help.", 'help.ask', 'Ask for help');
            }
            $without = $this->tax->withoutCode()->where('is_active', true)->count();
            $rows[] = $this->row($without === 0, false, 'HS codes on parts', $without === 1 ? 'One part has no HS code. It cannot be sold until it has one.' : "{$without} parts have no HS code. They cannot be sold until they have one.", 'inventory.parts.index', 'Show them', ['no_code' => 1]);
            if ($this->features->enabled('workshop', $device->branch_id)) {
                $rows[] = $this->row(filled($this->settings->get('tax.work_hs_code', $device->branch_id)), false, 'HS code for workshop labour', 'Without it a job with labour cannot be invoiced.', 'admin.settings.index', 'Settings, Tax');
            }
        }
        $tills = Till::where('branch_id', $device->branch_id)->where('is_active', true)->count();
        $rows[] = $this->row($tills === 0, true, 'Tills that sell without internet', "{$tills} are set up. A fiscal receipt cannot be made on them yet: stop them first.", 'sales.offline.index', 'Show them');

        return $rows;
    }

    public function ready(FiscalDevice $device): bool
    {
        return collect($this->of($device))->every(fn ($c) => $c['ok'] || ! $c['must']);
    }

    /** @return array<string, ?float> the rates this shop sells with; null = exempt */
    private function percents(): array
    {
        $rate = $this->pricing->vatRate();
        $used = Part::whereNotNull('vat_type')->distinct()->pluck('vat_type')->merge(PartCategory::whereNotNull('vat_type')->distinct()->pluck('vat_type'));

        return ["VAT {$rate}%" => $rate] + ($used->contains('zero') ? ['VAT 0% (zero-rated goods)' => 0.0] : []) + ($used->contains('exempt') ? ['Exempt goods' => null] : []);
    }

    private function allowed(array $config, ?float $percent): bool
    {
        $today = today()->toDateString();

        return collect($config['applicableTaxes'] ?? [])->contains(fn ($t) => substr($t['taxValidFrom'], 0, 10) <= $today && (empty($t['taxValidTill']) || substr($t['taxValidTill'], 0, 10) >= $today)
            && isset($t['taxPercent']) === ($percent !== null) && abs(($t['taxPercent'] ?? 0) - ($percent ?? 0)) < 0.001);
    }

    private function row(bool $ok, bool $must, string $label, string $wrong, ?string $route = null, ?string $action = null, array $params = []): array
    {
        return ['ok' => $ok, 'must' => $must, 'label' => $label, 'words' => $ok ? null : $wrong, 'route' => $ok ? null : $route, 'params' => $params, 'action' => $action];
    }
}
