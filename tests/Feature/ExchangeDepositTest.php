<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ExchangeDeposit;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Services\CashupService;
use App\Services\ReportService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Battery 1 000 + VAT, with R150 held until the old one comes in. */
class ExchangeDepositTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private Part $battery;

    private function buy(string $method = 'cash', bool $oldIn = false, float $pay = 1300, ?Customer $who = null)
    {
        $this->battery ??= tap($this->stocked('BATTERY', 1000, 600, 9))->update(['deposit_amount' => 150]);
        $this->stockIntoBooks();

        return $this->actingAs($this->owner)->post(route('sales.pos.store'), ['customer_id' => ($who ?? $this->customer)->id,
            'lines' => [['part_id' => $this->battery->id, 'qty' => 1, 'old_unit_in' => $oldIn]], 'payments' => [['method' => $method, 'amount' => $pay]]]);
    }

    public function test_the_deposit_is_held_and_is_not_a_sale(): void
    {
        $this->buy(pay: 1150)->assertSessionHasErrors(); // the deposit is part of what is due
        $this->buy()->assertSessionHasNoErrors();
        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $this->assertSame([1300.0, 150.0, 150.0], [(float) $invoice->total_incl, (float) $invoice->vat_amount, (float) $invoice->deposits_total]);
        $this->assertSame(150.0, $this->book('2310'));
        $this->assertSame(1000.0, $this->book('4100'));
        $this->assertSame(1150.0, app(ReportService::class)->netSales(now()->toDateString(), now()->toDateString()));
        foreach (['show', 'print', 'receipt'] as $page) {
            $this->get(route("sales.invoices.{$page}", $invoice))->assertOk();
        }
        $this->assertBooksAgree();
    }

    public function test_cash_back_when_the_old_one_comes_in_and_only_once(): void
    {
        $this->buy();
        $deposit = ExchangeDeposit::firstOrFail();
        $this->get(route('sales.exchange-deposits.index'))->assertOk();
        $this->post(route('sales.exchange-deposits.give-back', $deposit), ['mode' => 'refund_cash'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 1150.0], [$this->book('2310'), $this->book('1110')]);
        $this->assertSame(1150.0, app(ReportService::class)->netSales(now()->toDateString(), now()->toDateString()));
        $credit = SalesDocument::where('document_type', 'credit_note')->firstOrFail();
        $this->get(route('sales.credit-notes.show', $credit))->assertOk();
        $this->get(route('sales.credit-notes.print', $credit))->assertOk();
        $this->post(route('sales.exchange-deposits.give-back', $deposit), ['mode' => 'refund_cash'])->assertSessionHasErrors('deposit');
        $this->assertBooksAgree();
    }

    public function test_an_account_customer_gets_it_off_the_account(): void
    {
        $this->buy('account');
        $this->assertSame(1300.0, $this->customer->fresh()->arBalance());
        $this->post(route('sales.exchange-deposits.give-back', ExchangeDeposit::firstOrFail()), ['mode' => 'account'])->assertSessionHasNoErrors();
        $this->assertSame(1150.0, $this->customer->fresh()->arBalance());
        $this->assertBooksAgree();
    }

    public function test_old_unit_with_the_sale_then_sent_away_for_money(): void
    {
        $this->buy(oldIn: true, pay: 1150)->assertSessionHasNoErrors();
        $unit = ExchangeDeposit::firstOrFail();
        $this->assertSame(['returned', 0.0], [$unit->status, (float) $unit->amount]);
        $this->post(route('sales.exchange-deposits.send'), ['ids' => [$unit->id], 'to' => 'Scrap dealer', 'money' => 115, 'into' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(100.0, $this->book('4800'));
        $this->assertNotNull($unit->fresh()->unit_out_on);
        $this->post(route('sales.exchange-deposits.send'), ['ids' => [$unit->id], 'to' => 'Again'])->assertSessionHasErrors('deposit');
        $this->assertBooksAgree();
    }

    public function test_a_deposit_nobody_claims_becomes_income_after_the_time(): void
    {
        $this->buy();
        $deposit = ExchangeDeposit::firstOrFail();
        $this->post(route('sales.exchange-deposits.keep', $deposit))->assertSessionHasErrors('deposit');
        $this->travel((int) app(SettingsService::class)->get('sales.deposit_expiry_days') + 1)->days();
        $this->post(route('sales.exchange-deposits.keep', $deposit))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 130.43], [$this->book('2310'), $this->book('4800')]);
        $this->assertBooksAgree();
    }

    public function test_cash_up_counts_the_deposit_that_is_in_the_drawer(): void
    {
        $this->buy();
        $this->assertStringContainsString('1300', json_encode(app(CashupService::class)->forDay(now()->toDateString(), $this->north->id)));
    }
}
