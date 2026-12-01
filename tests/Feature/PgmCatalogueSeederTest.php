<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Services\SettingsService;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\PgmCatalogueSeeder;
use Database\Seeders\SalesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PgmCatalogueSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalogue(): void
    {
        (new CurrencySeeder)->run();
        (new SalesSeeder)->run();
        (new PgmCatalogueSeeder)->run();
    }

    public function test_seeds_the_full_catalogue_with_retail_prices_idempotently(): void
    {
        $this->seedCatalogue();
        $this->seedCatalogue();

        $this->assertSame(14, PartCategory::where('code', 'like', 'PGM-%')->count());
        $this->assertSame(171, Part::where('part_number', 'like', 'PGM-%')->count());
        $retail = PriceList::where('is_default', true)->value('id');
        $this->assertSame(170, PriceListItem::where('price_list_id', $retail)->count());

        $flash = Part::where('description', 'Flash Harry')->firstOrFail();
        $this->assertEquals(18.00, PriceListItem::where('part_id', $flash->id)->value('price'));
        $this->assertSame(0.0, (float) app(SettingsService::class)->get('tax.vat_rate_default'));
    }

    public function test_ranged_and_foreign_currency_lines(): void
    {
        $this->seedCatalogue();

        $tape = Part::where('description', 'Tape Measures')->firstOrFail();
        $this->assertEquals(1.00, PriceListItem::where('part_id', $tape->id)->value('price'));
        $this->assertStringContainsString('1.00 – 15.00 USD', $tape->notes);

        $books = Part::where('description', '32-Page Books')->firstOrFail();
        $this->assertFalse(PriceListItem::where('part_id', $books->id)->exists());
        $this->assertStringContainsString('6.33 ZAR', $books->notes);
    }
}
