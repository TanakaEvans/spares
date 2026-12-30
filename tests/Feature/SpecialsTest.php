<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Promotion;
use App\Models\SalesDocument;
use App\Services\BusinessRules;
use App\Services\LabelService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** A special changes the price by itself, everywhere the same (2.7). The part costs 40 and sells at 100 before VAT. */
class SpecialsTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function special(array $with = []): Promotion
    {
        return Promotion::create($with + ['name' => 'December', 'type' => 'percent', 'value' => 10, 'applies_to' => 'all', 'is_active' => true]);
    }

    /** resolve() and many() must say the same. */
    private function price(?Customer $customer = null, ?Part $part = null): float
    {
        $part ??= $this->part;
        $pricing = app(PricingService::class);
        $one = $pricing->resolve($part, $customer, $this->north->id);
        $many = $pricing->many([$part->id], $customer, $this->north->id)[$part->id];
        $this->assertSame([$one['price'], $one['source'], $one['was'] ?? null], [$many['price'], $many['source'], $many['was'] ?? null]);

        return $one['price'];
    }

    public function test_it_counts_on_its_days_and_the_cheapest_wins(): void
    {
        $s = $this->special(['starts_at' => now()->addDay()->toDateString(), 'ends_at' => now()->addDays(2)->toDateString()]);
        $this->assertSame(100.0, $this->price());
        $this->travel(2)->days(); // the last day
        $this->assertSame(90.0, $this->price());
        $this->special(['name' => 'Better', 'type' => 'fixed', 'value' => 23]); // with VAT: 20 before it
        $this->assertSame(80.0, $this->price());
        $this->travel(1)->days();
        $s->update(['value' => 50]); // over
        $this->assertSame(80.0, $this->price());
        $this->setSetting('feature.sales.specials', false);
        $this->assertSame(100.0, $this->price());
    }

    public function test_never_under_the_cost_or_the_lowest_price_of_the_owner(): void
    {
        $this->special(['value' => 100]);
        $this->assertSame(40.0, $this->price());
        $this->setSetting('rules.low_price', true);
        $this->setSetting('sales.minimum_markup_pct', 25);
        $lowest = app(BusinessRules::class)->lowestMarkup($this->north);
        $this->assertSame(round(40 * (1 + ($lowest ?? 0) / 100), 2), $this->price());
    }

    public function test_a_category_counts_for_what_is_under_it_and_a_customers_own_better_price_stays(): void
    {
        $top = PartCategory::create(['name' => 'Top', 'code' => 'TOPX']);
        $under = PartCategory::create(['name' => 'Under', 'code' => 'UNDX', 'parent_id' => $top->id]);
        $this->special(['applies_to' => 'category', 'category_id' => $top->id, 'value' => 20]);
        $this->assertSame(100.0, $this->price());
        $this->part->update(['category_id' => $under->id]);
        $this->part->refresh();
        $this->assertSame(80.0, $this->price());

        $list = PriceList::create(['name' => 'Own', 'type' => 'trade', 'is_active' => true]);
        PriceListItem::create(['price_list_id' => $list->id, 'part_id' => $this->part->id, 'price' => 75]);
        $this->customer->update(['price_list_id' => $list->id]);
        $this->assertSame(75.0, $this->price($this->customer->fresh()));
        PriceListItem::where('price_list_id', $list->id)->update(['price' => 95]);
        $this->assertSame(80.0, $this->price($this->customer->fresh())); // off 100, not off 95
        // Without any list price it comes off the price that is worked out from the cost.
        PriceListItem::query()->delete();
        $this->assertSame(round(round(40 * 1.4, 2) * 0.8, 2), $this->price());
    }

    public function test_the_till_shows_it_and_charges_it_and_a_label_does_not(): void
    {
        $this->special();
        $this->actingAs($this->owner);
        $hit = $this->getJson(route('sales.pos.part-lookup', ['q' => 'OFFICE-1']))->assertOk()->json();
        $this->assertStringContainsString('"special":"December","was":100', json_encode($hit));
        $this->post(route('sales.pos.store'), ['customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 207, 'tendered' => 207]]])->assertSessionHasNoErrors();
        $this->assertSame(207.0, (float) SalesDocument::latest('id')->value('total_incl'));
        [, $key] = ApiKey::make(['name' => 'Webshop', 'scopes' => ['prices.read'], 'user_id' => $this->owner->id, 'per_minute' => 100]);
        $this->getJson('/api/v1/prices?part_ids='.$this->part->id, ['Authorization' => "Bearer {$key}"])->assertJsonPath('data.0.from', 'special')->assertJsonPath('data.0.price_before_vat', '90.00');
        $this->assertSame(115.0, app(LabelService::class)->priceIncl($this->part, $this->north)['incl']);
    }

    public function test_the_screen_refuses_what_cannot_be(): void
    {
        $post = fn (array $with) => $this->actingAs($this->owner)->post(route('sales.promotions.store'), $with + ['name' => 'X', 'type' => 'percent', 'value' => 10, 'applies_to' => 'all']);
        $post(['value' => 120])->assertSessionHasErrors('value');
        $post(['applies_to' => 'category'])->assertSessionHasErrors('category_id');
        $post(['starts_at' => '2027-01-05', 'ends_at' => '2027-01-01'])->assertSessionHasErrors('ends_at');
        $post(['type' => 'fixed', 'value' => 120])->assertSessionHasNoErrors();
        $this->post(route('sales.promotions.toggle', Promotion::first()))->assertSessionHas('success');
        $this->assertFalse(Promotion::first()->is_active);
    }
}
