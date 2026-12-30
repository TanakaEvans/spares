<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\GlJournal;
use App\Models\GlPeriod;
use App\Models\OfflineSale;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\SupplierPriceList;
use App\Models\Till;
use App\Services\Health\HealthCheckRunner;
use App\Services\OfflineTillService;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

class SellingOfflineTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function till($branch = null, string $name = 'Counter'): array
    {
        $new = app(OfflineTillService::class)->register($branch ?? $this->north, $name, $this->owner);

        return [$new['till'], ['X-Till' => $new['till']->id, 'X-Till-Secret' => $new['secret']]];
    }

    /** What the till sends for so many of the one part at R100 before VAT. */
    private function slip(Till $till, int $no, float $qty = 1, array $more = []): array
    {
        $price = $more['price'] ?? 100;
        $excl = round($qty * $price, 2);
        $vat = round($excl * .15, 2);

        return array_diff_key($more, ['price' => 1]) + ['key' => (string) Str::uuid(), 'number' => sprintf('INV-%s-%06d', $till->code, $no), 'at' => now()->toIso8601String(), 'total' => $excl + $vat, 'vat_rate' => 15, 'seller_id' => $this->owner->id,
            'lines' => [['part_id' => $this->part->id, 'qty' => $qty, 'unit_price' => $price, 'discount_pct' => 0, 'excl' => $excl, 'vat' => $vat]],
            'payments' => [['method' => 'cash', 'amount' => $excl + $vat, 'tendered' => $excl + $vat]]];
    }

    private function send(array $head, array $sales, $by = null, int $waiting = 0)
    {
        return $this->actingAs($by ?? $this->owner)->postJson(route('sales.pos.offline.send'), ['sales' => $sales, 'waiting' => $waiting], $head);
    }

    private function stock($branch = null): float
    {
        return (float) StockLevel::where('part_id', $this->part->id)->where('branch_id', ($branch ?? $this->north)->id)->value('qty_on_hand');
    }

    private function assertBooksAgree(): void
    {
        $wrong = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->whereNotIn('key', ['stock_gl', 'offline_sales']);
        $this->assertSame([], $wrong->pluck('message')->all());
    }

    public function test_a_sale_made_without_internet_becomes_one_invoice_however_often_it_is_sent(): void
    {
        [$till, $head] = $this->till();
        $slip = $this->slip($till, 1, 2, ['at' => now()->subDays(1)->toIso8601String()]);

        $first = $this->send($head, [$slip])->assertOk()->json('results.0');
        $again = $this->send($head, [$slip, $slip])->assertOk()->json('results');

        $this->assertSame(['key' => $slip['key'], 'status' => 'saved', 'number' => $slip['number']], $first);
        $this->assertSame([$first, $first], $again);
        $invoice = SalesDocument::where('document_number', $slip['number'])->sole();
        $this->assertSame(1, SalesDocument::where('document_type', 'invoice')->count());
        $this->assertSame([230.0, 30.0, now()->subDay()->toDateString(), $this->owner->id], [(float) $invoice->total_incl, (float) $invoice->vat_amount, $invoice->document_date->toDateString(), $invoice->salesperson_id]);
        $this->assertSame(48.0, $this->stock());
        $this->assertSame(1, $till->fresh()->last_number);
        $this->assertNull(OfflineSale::sole()->remarks);
        $this->assertBooksAgree();
    }

    public function test_a_reply_lost_in_the_normal_till_does_not_sell_twice(): void
    {
        [$till, $head] = $this->till();
        $key = (string) Str::uuid();
        $online = ['customer_id' => Customer::walkIn()->id, 'sale_key' => $key, 'lines' => [['part_id' => $this->part->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115]]];
        $this->actingAs($this->owner)->post(route('sales.pos.store'), $online)->assertSessionHas('pos_sale');
        $number = SalesDocument::sole()->document_number;
        $this->post(route('sales.pos.store'), $online)->assertSessionHas('pos_sale', fn ($s) => $s['number'] === $number);

        $this->post(route('sales.pos.store'), ['payments' => [['method' => 'cash', 'amount' => 230]]] + $online)->assertSessionHasErrors('sale');

        $answer = $this->send($head, [$this->slip($till, 1, 1, ['key' => $key])])->json('results.0');
        $this->assertSame(['saved', $number], [$answer['status'], $answer['number']]);
        $this->assertSame(1, SalesDocument::count());
        $this->assertStringContainsString($number, OfflineSale::sole()->remarks[0]);

        // Same start, but the cashier changed the basket before selling offline: a person must look.
        $other = (string) Str::uuid();
        $this->post(route('sales.pos.store'), ['sale_key' => $other] + $online);
        $this->assertSame('stopped', $this->send($head, [$this->slip($till, 2, 3, ['key' => $other])])->json('results.0.status'));
        $this->assertSame(2, SalesDocument::count());
    }

    public function test_two_tills_may_sell_more_than_the_shelf_and_the_owner_is_told(): void
    {
        app(SettingsService::class)->set('inventory.allow_negative_stock', false);
        [$a, $headA] = $this->till(name: 'Counter');
        [$b, $headB] = $this->till(name: 'Back');
        $this->assertNotSame($a->code, $b->code);

        $this->send($headA, [$this->slip($a, 1, 30)])->assertJsonPath('results.0.status', 'saved');
        $this->send($headB, [$this->slip($b, 1, 30)])->assertJsonPath('results.0.status', 'saved');

        $this->assertSame(-10.0, $this->stock());
        $this->assertStringContainsString('the system now has -10', OfflineSale::where('till_id', $b->id)->sole()->remarks[0]);
        $this->actingAs($this->owner)->get(route('sales.offline.index'))->assertInertia(fn ($p) => $p->component('Sales/Offline', false)->has('check', 1)->has('tills', 2));
        $this->post(route('sales.offline.checked', OfflineSale::toCheck()->sole()))->assertSessionHas('success');
        $this->assertSame(0, OfflineSale::toCheck()->count());
        $this->assertBooksAgree();
    }

    public function test_the_price_on_the_slip_counts_and_differences_are_shown(): void
    {
        [$till, $head] = $this->till();
        $this->send($head, [$this->slip($till, 1, 1, ['price' => 80])])->assertJsonPath('results.0.status', 'saved');
        $this->assertSame(92.0, (float) SalesDocument::sole()->total_incl);
        $this->assertStringContainsString('sold at R80.00, the price now is R100.00', OfflineSale::sole()->remarks[0]);

        $before = $this->slip($till, 2, 1, ['vat_rate' => 14]);
        $before['lines'][0]['vat'] = 14.0;
        $before['total'] = $before['payments'][0]['amount'] = 114.0;
        $this->send($head, [$before])->assertJsonPath('results.0.status', 'saved');
        $this->assertSame(114.0, (float) SalesDocument::where('document_number', $before['number'])->value('total_incl'));
    }

    public function test_a_sale_that_cannot_be_saved_is_kept_and_can_be_tried_again(): void
    {
        [$till, $head] = $this->till();
        $bad = $this->slip($till, 1);
        $bad['lines'][0]['vat'] = 1.0;
        $gone = $this->slip($till, 2);
        $gone['lines'][0]['part_id'] = 999999;
        $results = $this->send($head, [$bad, $gone, $this->slip($till, 3), ['key' => 'x']])->assertOk()->json('results');
        $this->assertSame(['stopped', 'stopped', 'saved', 'unreadable'], array_column($results, 'status'));
        $this->assertSame(1, SalesDocument::count());
        $this->assertStringContainsString('do not add up', OfflineSale::where('sale_key', $bad['key'])->sole()->remarks[0]);

        $row = OfflineSale::where('sale_key', $gone['key'])->sole();
        $row->update(['payload' => ['lines' => $this->slip($till, 2)['lines']] + $row->payload]);
        $this->actingAs($this->owner)->post(route('sales.offline.retry', $row))->assertSessionHas('success');
        $this->assertSame('saved', $row->fresh()->status);
    }

    public function test_a_closed_month_keeps_its_books_and_cannot_close_while_a_till_is_away(): void
    {
        [$till, $head] = $this->till();
        $lastMonth = now()->startOfMonth()->subDays(3);
        $period = GlPeriod::whereDate('start_date', '<=', $lastMonth)->whereDate('end_date', '>=', $lastMonth)->sole();
        $till->update(['last_seen_at' => $lastMonth]);
        $this->actingAs($this->owner)->post(route('finance.periods.transition', $period), ['action' => 'close'])->assertSessionHasErrors('action');
        $till->update(['last_seen_at' => now()]);
        $this->post(route('finance.periods.transition', $period), ['action' => 'close'])->assertSessionHasNoErrors();

        $this->send($head, [$this->slip($till, 1, 1, ['at' => $lastMonth->toIso8601String()])])->assertJsonPath('results.0.status', 'saved');
        $invoice = SalesDocument::sole();
        $this->assertSame($lastMonth->toDateString(), $invoice->document_date->toDateString());
        $this->assertTrue(GlJournal::find($invoice->gl_journal_id)->journal_date->isToday());
        $this->assertStringContainsString('month is closed', OfflineSale::sole()->remarks[0]);
    }

    public function test_the_copy_holds_no_costs_and_only_this_pc_gets_it(): void
    {
        [$till, $head] = $this->till();
        $cashier = $this->person('Cashier');
        app(SettingsService::class)->set('rules.low_price', true);
        app(SettingsService::class)->set('sales.minimum_markup_pct', 140); // lowest R96 on a cost of R40
        app(SettingsService::class)->set('sales.max_discount_without_approval', 10);

        $copy = $this->actingAs($cashier)->getJson(route('sales.pos.offline.data'), $head)->assertOk();
        $this->assertSame([15, 10], [$copy->json('shop.vat_rate'), $copy->json('shop.max_discount')]);
        $mine = collect($copy->json('parts'))->firstWhere('number', 'OFFICE-1');
        $this->assertSame([100, 4, 50], [$mine['price'], $mine['discount'], $mine['stock']]);
        $this->assertDoesNotMatchRegularExpression('/cost|balance|Account Customer|margin/i', $copy->getContent());

        $this->getJson(route('sales.pos.offline.data'), ['X-Till-Secret' => 'guess'] + $head)->assertNotFound();
        $this->post(route('sales.offline.register'), ['name' => 'Mine'])->assertForbidden();
        $elsewhere = $this->person('Cashier', $this->south);
        $this->send($head, [], $elsewhere)->assertForbidden();

        $this->actingAs($this->owner)->post(route('sales.offline.stop', $till))->assertSessionHas('success');
        $this->getJson(route('sales.pos.offline.data'), $head)->assertStatus(410);
        $this->send($head, [$this->slip($till, 1)], $cashier)->assertJsonPath('results.0.status', 'saved')->assertJsonPath('active', false);
    }

    public function test_prices_for_many_parts_are_the_prices_of_the_till(): void
    {
        $supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => 'S', 'payment_terms_days' => 30]);
        $list = SupplierPriceList::create(['supplier_id' => $supplier->id, 'name' => 'L', 'effective_date' => now(), 'status' => 'active']);
        $parts = Part::factory()->count(3)->create();
        $list->items()->create(['part_id' => $parts[0]->id, 'supplier_part_number' => 'X1', 'cost_price' => 33.33]);
        StockLevel::create(['part_id' => $parts[1]->id, 'branch_id' => $this->north->id, 'qty_on_hand' => 1, 'average_cost' => 12.5]);
        $pricing = app(PricingService::class);
        $ids = [$this->part->id, ...$parts->pluck('id')->all()];
        foreach ([Customer::walkIn(), $this->customer] as $customer) {
            $many = $pricing->many($ids, $customer, $this->north->id);
            foreach ($ids as $id) {
                $one = $pricing->resolve($id, $customer, $this->north->id);
                $this->assertSame([$one['price'], $one['cost']], [$many[$id]['price'], $many[$id]['cost']]);
            }
        }
    }

    public function test_the_kept_page_opens_without_a_login(): void
    {
        $this->withoutVite()->get('/sell-offline')->assertOk();
    }
}
