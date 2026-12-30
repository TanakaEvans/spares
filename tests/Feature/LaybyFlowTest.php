<?php

namespace Tests\Feature;

use App\Models\Layby;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Services\CashupService;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\OwnerOverviewService;
use App\Services\SettingsService;
use App\Services\SpecialOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** A lay-by: goods kept aside, money in the books, an invoice when it is collected. */
class LaybyFlowTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    /** Two filters: 200 without VAT, 230 with it. */
    private function start(array $payments = [['method' => 'cash', 'amount' => 80]], float $qty = 2)
    {
        return $this->actingAs($this->owner)->post(route('sales.laybys.store'), ['customer_id' => $this->customer->id, 'lines' => [['part_id' => $this->filter->id, 'qty' => $qty]], 'payments' => $payments]);
    }

    private function open(array $payments = [['method' => 'cash', 'amount' => 80]]): Layby
    {
        $this->stockIntoBooks();
        $this->start($payments)->assertSessionHasNoErrors();

        return Layby::latest('id')->firstOrFail();
    }

    private function old(float $paid = 150): Layby
    {
        $this->stockIntoBooks();
        $this->actingAs($this->owner);
        $layby = Layby::create(['layby_number' => 'LB-OLD', 'customer_id' => $this->customer->id, 'branch_id' => $this->north->id, 'total' => 500, 'deposit_paid' => $paid, 'status' => 'active']);
        $layby->payments()->create(['amount' => $paid, 'method' => 'cash', 'paid_on' => now()->toDateString()]);

        return $layby;
    }

    private function kept(): float
    {
        return (float) StockLevel::where('part_id', $this->filter->id)->value('qty_reserved');
    }

    private function pay(Layby $layby, float $amount, string $method = 'cash')
    {
        return $this->post(route('sales.laybys.payment', $layby), ['payments' => [['method' => $method, 'amount' => $amount]]]);
    }

    public function test_from_deposit_to_collected(): void
    {
        $layby = $this->open();
        $this->assertSame([230.0, 80.0, 2.0], [(float) $layby->total, (float) $layby->deposit_paid, $this->kept()]);
        $this->assertSame([80.0, 80.0, 0.0], [$this->book('2300'), $this->book('1110'), $this->book('4100')]);
        $this->assertBooksAgree();

        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasErrors('layby'); // not paid up
        $this->pay($layby, 150.01)->assertSessionHasErrors('payments');
        $this->pay($layby, 50, 'account')->assertSessionHasErrors('payments');
        $this->pay($layby, 150, 'card')->assertSessionHasNoErrors();
        $this->assertTrue($layby->fresh()->isReady());
        $this->assertSame(0, SalesDocument::where('document_type', 'invoice')->count());
        $this->get(route('sales.laybys.index', ['status' => 'ready']))->assertOk()->assertInertia(fn ($p) => $p->has('laybys.data', 1)->where('stats.ready', 1));

        $day = app(CashupService::class)->forDay(today()->toDateString(), $this->north->id)['totals'];
        $this->assertSame([80.0, 150.0], [(float) $day['cash'], (float) $day['card']]);

        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasNoErrors();
        $invoice = $layby->fresh()->invoice;
        $this->assertSame(['completed', 230.0, 30.0], [$layby->fresh()->status, (float) $invoice->total_incl, (float) $invoice->vat_amount]);
        $this->assertSame([0.0, 80.0, 150.0, 200.0, 30.0, 80.0], array_map($this->book(...), ['2300', '1110', '1120', '4100', '2210', '5100']));
        $this->assertSame([0.0, 4.0], [$this->kept(), (float) StockLevel::where('part_id', $this->filter->id)->value('qty_on_hand')]);
        $this->assertBooksAgree();

        // The invoice brings no new money, and nothing happens twice.
        $this->assertSame(230.0, (float) app(CashupService::class)->forDay(today()->toDateString(), $this->north->id)['totals']['banked']);
        $this->assertSame(230.0, SpecialOrderService::depositsTaken(today()->toDateString(), today()->toDateString(), $this->north->id));
        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasErrors('layby');
        $this->pay($layby, 1)->assertSessionHasErrors('payments');
        $this->post(route('sales.laybys.cancel', $layby), ['keep' => 0])->assertSessionHasErrors('keep');
        $this->get(route('sales.laybys.show', $layby))->assertOk()->assertInertia(fn ($p) => $p->where('layby.invoice.id', $invoice->id)->has('layby.goods', 1)->has('layby.payments', 2));
        $this->get(route('sales.invoices.show', $invoice))->assertOk()->assertInertia(fn ($p) => $p->where('related.layby.id', $layby->id));
    }

    public function test_goods_must_be_here_and_the_customer_known(): void
    {
        $this->open();
        $this->start(qty: 5)->assertSessionHasErrors('payments'); // 6 on the shelf, 2 kept aside
        $this->assertSame([1, 2.0, 80.0], [Layby::count(), $this->kept(), $this->book('2300')]);
        $this->get(route('sales.orders.index'))->assertInertia(fn ($p) => $p->has('orders.data', 0));
        $this->get(route('sales.laybys.create'))->assertOk();
    }

    public function test_the_agreed_price_stays_when_price_and_vat_change(): void
    {
        $layby = $this->open([['method' => 'cash', 'amount' => 230]]);
        PriceListItem::where('part_id', $this->filter->id)->update(['price' => 300]);
        config(['countries.packs.ZA.dated' => ['tax.vat_rate_default' => [['from' => '2018-04-01', 'value' => 20]]] + config('countries.packs')['ZA']['dated']]);
        app(SettingsService::class)->flush();
        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasNoErrors();
        $invoice = $layby->fresh()->invoice;
        $this->assertSame([230.0, 191.67, 38.33], [(float) $invoice->total_incl, (float) $invoice->subtotal_excl, (float) $invoice->vat_amount]);
        $this->assertBooksAgree();
    }

    public function test_cancel_gives_the_money_back_and_frees_the_goods(): void
    {
        $layby = $this->open();
        $this->pay($layby, 50, 'card')->assertSessionHasNoErrors();
        $this->post(route('sales.laybys.cancel', $layby), ['keep' => 130.01])->assertSessionHasErrors('keep');
        $this->post(route('sales.laybys.cancel', $layby), ['keep' => 11.5])->assertSessionHasNoErrors();
        // The card payment goes back whole, the cash less what the shop keeps (10 and its VAT).
        $this->assertSame([0.0, 11.5, 0.0, 10.0, 1.5], array_map($this->book(...), ['2300', '1110', '1120', '4800', '2210']));
        $this->assertSame([0.0, 'cancelled', 11.5], [$this->kept(), $layby->fresh()->status, (float) $layby->fresh()->kept_amount]);
        $this->assertSame(11.5, (float) app(CashupService::class)->forDay(today()->toDateString(), $this->north->id)['totals']['banked']);
        $this->assertBooksAgree();
    }

    public function test_no_money_goes_back_that_is_not_in_the_till(): void
    {
        $layby = $this->open();
        $this->gl()->post('manual', now(), 'Banked', [['account' => '1120', 'debit' => 70, 'credit' => 0], ['account' => '1110', 'debit' => 0, 'credit' => 70]], branch: $this->north->id, fromSubLedger: true);
        $this->post(route('sales.laybys.cancel', $layby), ['keep' => 0])->assertSessionHasErrors('keep');
        $this->assertSame([80.0, 2.0, 'active'], [$this->book('2300'), $this->kept(), $layby->fresh()->status]);
    }

    private function gl(): GlPostingService
    {
        return app(GlPostingService::class);
    }

    public function test_an_older_lay_by_gets_its_goods_at_the_agreed_total(): void
    {
        $layby = $this->old();
        $this->assertSame(0.0, $this->book('2300'));
        $this->assertSame(0.0, (float) app(CashupService::class)->forDay(today()->toDateString(), $this->north->id)['totals']['banked']); // that day was counted without it
        $warn = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->firstWhere('key', 'layby_gl');
        $this->assertSame('warn', $warn['status']);

        $this->get(route('sales.laybys.create', ['for' => $layby->id]))->assertOk()->assertInertia(fn ($p) => $p->where('old.id', $layby->id));
        $goods = ['lines' => [['part_id' => $this->filter->id, 'qty' => 3], ['part_id' => $this->oil->id, 'qty' => 1]]];
        $this->post(route('sales.laybys.goods', $layby), $goods)->assertSessionHasNoErrors();
        $this->post(route('sales.laybys.goods', $layby), $goods)->assertSessionHasErrors('goods');
        $this->assertSame([500.0, 3.0, 150.0, 0.0], [(float) $layby->fresh()->document->total_incl, $this->kept(), $this->book('2300'), $this->book('1110')]);
        $this->pay($layby, 350)->assertSessionHasNoErrors();
        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasNoErrors();
        $this->assertSame([500.0, 0.0, 350.0], [(float) $layby->fresh()->invoice->total_incl, $this->book('2300'), $this->book('1110')]);
        $this->assertBooksAgree();
    }

    public function test_a_kit_on_lay_by_keeps_its_price(): void
    {
        $this->stockIntoBooks();
        $this->actingAs($this->owner)->post(route('sales.laybys.store'), ['customer_id' => $this->customer->id, 'kits' => [['kit_id' => $this->kit->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 575]]])->assertSessionHasNoErrors();
        $layby = Layby::firstOrFail();
        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasNoErrors();
        $this->assertSame([575.0, 2], [(float) $layby->fresh()->invoice->total_incl, $layby->fresh()->invoice->lines()->whereNotNull('kit_ref')->count()]);
        $this->assertBooksAgree();
    }

    public function test_the_owner_sees_the_money_on_the_day_it_came(): void
    {
        $layby = $this->open([['method' => 'cash', 'amount' => 230]]);
        $in = fn () => (new \ReflectionMethod(OwnerOverviewService::class, 'moneyIn'))->invoke(app(OwnerOverviewService::class), today()->toDateString(), today()->toDateString(), $this->north->id);
        $this->assertSame(230.0, $in());
        $this->travel(1)->days();
        $this->post(route('sales.laybys.hand-over', $layby))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $in());
    }
}
