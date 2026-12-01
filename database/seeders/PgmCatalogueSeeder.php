<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\UnitOfMeasure;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * PGM Hardware and Stationery (Maridzi) — the shop's own price list catalogue,
 * loaded from database/data/pgm/ (categories.csv + catalogue.csv): 14 sections,
 * 171 items, each on the default retail price list at its catalogue price.
 *
 * - Prices are the shop's final shelf prices in USD (the base currency), so the
 *   default VAT rate is set to 0% while it is still at the shipped default.
 * - Ranged prices ("$1–$15") seed at the lower bound; the range goes in notes.
 * - Lines priced in another currency (the rand-priced 32-page books) carry no
 *   price-list entry (no exchange rate is invented); the price is kept in notes.
 *   Until a list price is added it is cost-plus priced once stocked, or priced
 *   manually at the till while it has no known cost.
 * - No stock is seeded; stock arrives via receiving or opening balances.
 *
 * Idempotent (updateOrCreate on part_number / category code).
 */
class PgmCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->csv('units_of_measure.csv') as $row) {
            UnitOfMeasure::updateOrCreate(['abbreviation' => $row['abbreviation']], $row);
        }
        $units = UnitOfMeasure::pluck('id', 'abbreviation');

        foreach ($this->csv('pgm/categories.csv') as $row) {
            PartCategory::updateOrCreate(['code' => $row['code']], [
                'name' => $row['name'],
                'sort_order' => (int) $row['sort_order'],
                'is_active' => true,
            ]);
        }
        $categories = PartCategory::pluck('id', 'code');

        $retail = PriceList::where('is_default', true)->first()
            ?? PriceList::updateOrCreate(['name' => 'Standard Retail'], ['type' => 'retail', 'is_default' => true, 'is_active' => true]);
        $base = Currency::where('is_base', true)->value('code');

        $parts = 0;
        $priced = 0;
        foreach ($this->csv('pgm/catalogue.csv') as $row) {
            $notes = null;
            if ($row['price_max'] !== null) {
                $notes = "Catalogue price range: {$row['price']} – {$row['price_max']} {$row['currency']} (varies by size).";
            } elseif ($row['currency'] !== $base) {
                $notes = "Catalogue price: {$row['price']} {$row['currency']} — no USD list price; add one to the retail price list (until then the till prices it from cost).";
            }

            $part = Part::updateOrCreate(['part_number' => $row['part_number']], [
                'description' => $row['description'],
                'short_description' => Str::limit($row['description'], 40, ''),
                'category_id' => $categories[$row['category_code']],
                'unit_id' => $units[$row['unit']] ?? $units['ea'],
                'is_oem' => false,
                'is_active' => true,
                'is_discontinued' => false,
                'notes' => $notes,
            ]);
            $parts++;

            if ($row['currency'] === $base) {
                PriceListItem::updateOrCreate(
                    ['price_list_id' => $retail->id, 'part_id' => $part->id],
                    ['price' => $row['price']]
                );
                $priced++;
            }
        }

        $settings = app(SettingsService::class);
        $registry = config('settings_registry');
        if ($settings->get('tax.vat_rate_default') == ($registry['tax.vat_rate_default']['default'] ?? null)) {
            $settings->set('tax.vat_rate_default', 0);
        }

        $this->command?->info("PGM catalogue seeded: {$categories->filter(fn ($id, $code) => str_starts_with($code, 'PGM-'))->count()} sections, {$parts} items, {$priced} retail prices.");
    }

    private function csv(string $file): \Generator
    {
        $handle = fopen(database_path("data/{$file}"), 'r');
        $header = fgetcsv($handle);

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === count($header)) {
                yield array_combine($header, array_map(fn ($v) => $v === '' ? null : trim($v), $row));
            }
        }

        fclose($handle);
    }
}
