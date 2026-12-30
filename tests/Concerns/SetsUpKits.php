<?php

namespace Tests\Concerns;

use App\Models\Branch;
use App\Models\Kit;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\OpeningBalanceService;
use App\Services\SettingsService;
use App\Services\StockLedgerService;

/** An office with oil, a filter and a plug, and a kit that holds them. */
trait SetsUpKits
{
    use SetsUpAnOffice {
        setUp as private officeSetUp;
    }

    private Part $filter;

    private Part $oil;

    private Kit $kit;

    protected function setUp(): void
    {
        $this->officeSetUp();
        $this->filter = $this->stocked('FILTER-1', 100, 40, 6);
        $this->oil = $this->stocked('OIL-5W30', 80, 50, 23);
        $this->kit = $this->makeKit(['name' => 'Service', 'service_km' => 10000, 'service_months' => 12], [[$this->filter, 1], [$this->oil, 5]]);
    }

    private function stocked(string $number, float $price, float $cost, float $qty, ?Branch $at = null): Part
    {
        $part = Part::factory()->create(['part_number' => $number, 'description' => "Part {$number}"]);
        PriceListItem::create(['price_list_id' => PriceList::where('is_default', true)->value('id'), 'part_id' => $part->id, 'price' => $price]);
        if ($qty > 0) {
            app(StockLedgerService::class)->post($part->id, $at ?? $this->north, 'OPENING_BALANCE', $qty, $cost, 'Test', 1);
        }

        return $part;
    }

    /** @param list<array{0: Part, 1: float|int}> $parts */
    private function makeKit(array $kit, array $parts): Kit
    {
        $made = Kit::create($kit + ['code' => 'KIT-T'.(Kit::withTrashed()->count() + 1), 'kind' => 'service', 'pricing' => 'add_up', 'is_active' => true]);
        foreach ($parts as $i => [$part, $qty]) {
            $made->lines()->create(['sort_order' => $i, 'type' => 'part', 'part_id' => $part->id, 'qty' => $qty, 'may_swap' => true]);
        }

        return $made->fresh('lines');
    }

    private function book(string $account): float
    {
        return app(GlPostingService::class)->accountBalance($account);
    }

    /** Every figure in the shop still agrees with the books. */
    private function assertBooksAgree(): void
    {
        $red = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->values();
        $this->assertCount(0, $red, $red->toJson());
    }

    private function stockIntoBooks(): void
    {
        app(OpeningBalanceService::class)->postOpeningInventory($this->owner->id);
    }

    private function turn(string $feature, bool $on): void
    {
        app(SettingsService::class)->set("feature.{$feature}", $on);
    }
}
