<?php

namespace Tests\Feature\Fiscal;

use App\Fiscal\FiscalConnect;
use App\Fiscal\FiscalDocuments;
use App\Fiscal\FiscalException;
use App\Fiscal\FiscalPaper;
use App\Fiscal\FiscalService;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Fiscal\Zimbabwe\DeviceKey;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\LabourCode;
use App\Models\Part;
use App\Models\PayWay;
use App\Models\PriceList;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\CountryService;
use App\Services\CurrencyService;
use App\Services\DocumentIdentityService;
use App\Services\ExchangeDepositService;
use App\Services\JobCardService;
use App\Services\PayWayService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\StockLedgerService;
use App\Services\WorkshopInvoiceService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeZimra;
use Tests\TestCase;

/** The sales, workshop invoices and returns of a shop that is connected with ZIMRA (docs/tasks/23, Phase 22). */
class FiscalSalesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Customer $walkIn;

    private Part $part;

    private User $boss;

    private FakeZimra $zimra;

    private FiscalDevice $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 08:00:00');
        Queue::fake();
        config(['setup.company.country' => 'Zimbabwe']);
        Company::create(['name' => 'Test Spares', 'country' => 'Zimbabwe']);
        app(CountryService::class)->forget();
        foreach ([ChartOfAccountsSeeder::class, FinancialPeriodSeeder::class, NumberSequenceSeeder::class, CurrencySeeder::class] as $seeder) {
            (new $seeder)->run();
        }
        $this->branch = Branch::factory()->create();
        $list = PriceList::create(['name' => 'Retail', 'type' => 'retail', 'is_default' => true]);
        $this->walkIn = Customer::create(['customer_number' => 'WALK-IN', 'type' => 'cash', 'name' => 'Cash Customer', 'is_walk_in' => true, 'price_list_id' => $list->id, 'credit_limit' => 0]);
        $this->part = $this->part(['hs_code' => '87083010', 'description' => 'Brake pads']);
        $this->boss = User::factory()->create(['password_changed_at' => now()]);
        $this->boss->roles()->attach(Role::firstOrCreate(['name' => 'Superuser'], ['description' => 'All']));
        app(PayWayService::class)->startWith();
        app(CurrencyService::class)->captureRate('ZWG', 26.7341, 26.7341, '2026-12-22');

        $key = DeviceKey::make();
        $this->zimra = new FakeZimra(openssl_pkey_get_details(openssl_csr_get_public_key($key->request('SP-1', 187)))['key']);
        $this->device = FiscalDevice::create(['branch_id' => $this->branch->id, 'country' => 'ZW', 'device_no' => 187, 'serial_no' => 'SP-1', 'private_key' => $key->pem(), 'certificate' => 'CERT', 'starts_on' => '2026-12-22']);
        $this->work();
    }

    private function part(array $more): Part
    {
        $part = Part::factory()->create($more);
        app(StockLedgerService::class)->post($part->id, $this->branch, 'OPENING_BALANCE', 100, 2, 'Test', 1);

        return $part;
    }

    private function work(): void
    {
        app(FiscalService::class)->work($this->device->refresh(), true);
    }

    private function line(float $qty, float $price, ?Part $part = null, array $more = []): array
    {
        return ['part_id' => ($part ?? $this->part)->id, 'qty' => $qty, 'unit_price' => $price] + $more;
    }

    private function total(array $lines): float
    {
        $pricing = app(PricingService::class);
        $rows = $pricing->settle(array_map(fn ($l) => $pricing->lineMaths($l), $lines));

        return round(array_sum(array_column($rows, 'line_total_incl')) + ExchangeDepositService::total($lines), 2);
    }

    private function sell(array $lines, ?array $payments = null, ?Customer $to = null): SalesDocument
    {
        return app(SalesPostingService::class)->postInvoice($to ?? $this->walkIn, $this->branch->id, $lines, $payments ?? [['method' => 'cash', 'amount' => $this->total($lines)]], $this->boss->id);
    }

    private function of(SalesDocument $doc): ?FiscalReceipt
    {
        return app(FiscalDocuments::class)->of($doc->id);
    }

    private function zimraTakes(int $receipts): void
    {
        $this->work();
        app(FiscalService::class)->closeDay($this->device->refresh());
        $this->work();
        $this->assertSame([[], $receipts, 'FiscalDayClosed'], [$this->zimra->red, count($this->zimra->receipts), $this->zimra->status]);
        $this->assertNull($this->device->refresh()->problem);
    }

    public function test_a_sale_and_its_receipt_have_the_same_figures(): void
    {
        $food = $this->part(['hs_code' => '10059000', 'vat_type' => 'zero']);
        $free = $this->part(['hs_code' => '49019900', 'vat_type' => 'exempt']);
        $farm = Customer::create(['customer_number' => 'C-1', 'type' => 'business', 'name' => 'Farm Ltd', 'tin' => '2000999999', 'vat_number' => '220999999', 'credit_limit' => 1000]);
        $lines = [$this->line(3, 7.77), $this->line(1.5, 13.13, null, ['discount_pct' => 7]), $this->line(2, 4.99, $food), $this->line(1, 9.35, $free)];
        $total = $this->total($lines);
        $invoice = $this->sell($lines, [['method' => 'cash', 'amount' => 10], ['method' => 'card', 'amount' => 5], ['method' => 'account', 'amount' => round($total - 15, 2)]], $farm);

        $m = $this->of($invoice)->message;
        $this->assertSame([$invoice->document_number, 'USD', 'InvoiceA4'], [$m['invoiceNo'], $m['receiptCurrency'], $m['receiptPrintForm']]);
        $this->assertEqualsWithDelta((float) $invoice->total_incl, $m['receiptTotal'], 0.001);
        $this->assertEqualsWithDelta((float) $invoice->vat_amount, array_sum(array_column($m['receiptTaxes'], 'taxAmount')), 0.001, 'VAT in the books is the VAT at ZIMRA');
        $this->assertSame(['Cash', 'Card', 'Credit'], array_column($m['receiptPayments'], 'moneyTypeCode'));
        $this->assertSame(['buyerRegisterName' => 'Farm Ltd', 'buyerTIN' => '2000999999', 'VATNumber' => '220999999'], $m['buyerData']);
        $this->zimraTakes(1);
    }

    public function test_paid_in_zig_the_receipt_is_in_zig_and_so_is_the_return(): void
    {
        $lines = [$this->line(1, 3.33), $this->line(1, 3.33), $this->line(1, 3.33)];
        $total = $this->total($lines);
        $zig = PayWay::where('code', 'cash_zwg')->first();
        $wallet = PayWay::where('code', 'ecocash_zwg')->first();
        $this->sell($lines, [['method' => 'cash', 'way' => $zig->id, 'amount' => $total]]); // so there is ZiG in the till
        $invoice = $this->sell($lines, [['method' => 'cash', 'way' => $zig->id, 'amount' => 5], ['method' => 'eft', 'way' => $wallet->id, 'amount' => round($total - 5, 2), 'reference' => 'MP1']]);
        $receipt = $this->of($invoice);
        $this->assertSame(['ZWG', number_format(round($total * 26.7341, 2), 2, '.', '')], [$receipt->currency, $receipt->total]);
        $this->assertSame(['Cash', 'MobileWallet'], array_column($receipt->message['receiptPayments'], 'moneyTypeCode'));

        // Line by line back, each rounded by itself: together never more than was sold.
        foreach ($invoice->lines as $l) {
            app(SalesPostingService::class)->postCreditNote($invoice->refresh(), [['line_id' => $l->id, 'qty' => 1]], 'refund_cash', 'Wrong part', $this->boss->id);
        }
        $this->assertLessThan(0.06, abs((float) $receipt->total + (float) FiscalReceipt::where('original_id', $receipt->id)->sum('total')));
        $this->assertSame(['ZWG'], FiscalReceipt::distinct()->pluck('currency')->all());
        $this->zimraTakes(5);
    }

    public function test_a_deposit_for_an_old_unit_is_not_on_the_receipt(): void
    {
        $lines = [$this->line(1, 100, null, ['deposit_unit' => 20])];
        $total = $this->total($lines);
        $invoice = $this->sell($lines, [['method' => 'card', 'amount' => round($total - 15, 2)], ['method' => 'cash', 'amount' => 15]]);
        $this->assertEqualsWithDelta(20, (float) $invoice->deposits_total, 0.001);
        $m = $this->of($invoice)->message;
        $this->assertEqualsWithDelta($total - 20, $m['receiptTotal'], 0.001);
        $this->assertSame([['moneyTypeCode' => 'Card', 'paymentAmount' => round($total - 20, 2)]], $m['receiptPayments']);
        $this->zimraTakes(1);
    }

    public function test_a_sale_that_zimra_would_refuse_leaves_nothing_behind(): void
    {
        $bare = $this->part(['hs_code' => null, 'description' => 'Wiper blade']);
        $before = [SalesDocument::count(), (float) StockLevel::sum('qty_on_hand')];
        try {
            $this->sell([$this->line(1, 5, $bare)]);
            $this->fail('A part without an HS code cannot be sold.');
        } catch (FiscalException $e) {
            $this->assertStringContainsString('Wiper blade needs an HS code', $e->userMessage());
        }
        $this->assertSame([...$before, 0], [SalesDocument::count(), (float) StockLevel::sum('qty_on_hand'), $this->device->refresh()->last_global_no]);

        // The till says it to the cashier.
        $this->actingAs($this->boss)->post(route('sales.pos.store'), ['customer_id' => $this->walkIn->id, 'lines' => [['part_id' => $bare->id, 'qty' => 1, 'manual_price' => 9]], 'payments' => [['method' => 'cash', 'amount' => 9]]])
            ->assertSessionHasErrors();
        $this->assertSame(0, FiscalReceipt::count());
    }

    public function test_older_sales_other_branches_and_days_before_the_start_stay_as_they_were(): void
    {
        $this->device->update(['starts_on' => '2026-12-23']);
        $old = $this->sell([$this->line(1, 10)]);
        $this->assertNull($this->of($old));
        $this->travelTo('2026-12-23 09:00:00');
        $new = $this->sell([$this->line(1, 10)]);
        $this->assertSame(1, $this->of($new)->global_no);
        $back = app(SalesPostingService::class)->postCreditNote($old, [['line_id' => $old->lines[0]->id, 'qty' => 1]], 'refund_cash', 'Wrong part', $this->boss->id);
        $this->assertNull($this->of($back), 'ZIMRA never saw that sale');
    }

    public function test_a_workshop_invoice_needs_a_code_for_labour(): void
    {
        $customer = Customer::create(['customer_number' => 'C-2', 'type' => 'individual', 'name' => 'Rudo', 'credit_limit' => 500]);
        $service = app(JobCardService::class);
        $job = $service->create($this->branch->id, ['customer_id' => $customer->id, 'reported_fault' => 'Brakes']);
        $code = LabourCode::create(['code' => 'BRK', 'description' => 'Fit brake pads', 'default_hours' => 1, 'default_rate' => 25, 'is_active' => true]);
        $service->addLabour($job->fresh(), ['labour_code_id' => $code->id, 'hours' => 1.5]);
        $job->update(['status' => 'completed']);
        try {
            app(WorkshopInvoiceService::class)->invoiceJob($job->fresh(['labours', 'parts']), []);
            $this->fail('Labour without an HS code cannot be invoiced.');
        } catch (FiscalException $e) {
            $this->assertStringContainsString('Fit brake pads needs an HS code', $e->userMessage());
        }
        $this->setSetting('tax.work_hs_code', '9987');
        $invoice = app(WorkshopInvoiceService::class)->invoiceJob($job->fresh(['labours', 'parts']), []);
        $m = $this->of($invoice)->message;
        $this->assertSame(['InvoiceA4', '9987', 'Credit'], [$m['receiptPrintForm'], $m['receiptLines'][0]['receiptLineHSCode'], $m['receiptPayments'][0]['moneyTypeCode']]);
        $this->zimraTakes(1);
    }

    public function test_paper_shows_what_was_signed(): void
    {
        $farm = Customer::create(['customer_number' => 'C-1', 'type' => 'business', 'name' => 'Farm Ltd', 'tin' => '2000999999', 'credit_limit' => 1000]);
        $lines = [$this->line(3, 10), $this->line(1, 5, $this->part(['hs_code' => '49019900', 'vat_type' => 'exempt', 'description' => 'Workshop manual']))];
        $invoice = $this->sell($lines, [['method' => 'cash', 'amount' => $this->total($lines), 'tendered' => 50]], $farm);
        $back = app(SalesPostingService::class)->postCreditNote($invoice, [['line_id' => $invoice->lines[0]->id, 'qty' => 1]], 'refund_cash', 'Wrong part', $this->boss->id);
        $paper = app(FiscalPaper::class);
        $common = ['footerText' => 'Thank you', 'identity' => app(DocumentIdentityService::class)->for($this->branch)];

        $receipt = $this->of($invoice);
        foreach (['fiscal-receipt', 'fiscal-invoice'] as $view) {
            $html = view("print.{$view}", $common + ['f' => $paper->receipt($receipt), 'doc' => $invoice->load('payments.way')])->render();
            foreach (['FISCAL TAX INVOICE', 'Harare Spares', '2000123456', '220123456', '1/1', $invoice->document_number, 'Farm Ltd', '2000999999', '39.65', '15.5%', 'Exempt', 'Change', '>'.$receipt->qr_code.'<', 'https://fdmstest.zimra.co.zw', 'TEST ONLY'] as $words) {
                $this->assertStringContainsString($words, $html, $view);
            }
        }
        $html = view('print.fiscal-invoice', $common + ['f' => $paper->receipt($this->of($back)), 'doc' => $back->load('payments')])->render();
        foreach (['CREDIT NOTE', 'CREDITED INVOICE', '2/2', '-11.55', 'Wrong part'] as $words) {
            $this->assertStringContainsString($words, $html);
        }
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/', $receipt->qr_code);
        $day = $paper->day($receipt->day);
        $this->assertSame(['X REPORT', [1, 39.65], [1, -11.55]], [$day['title'], $day['currencies']['USD']['invoices'], $day['currencies']['USD']['returns']]);
        $this->assertEqualsWithDelta(28.10, array_sum(array_column($day['currencies']['USD']['taxes'], 'gross')), 0.001);

        $this->actingAs($this->boss);
        foreach ([route('sales.invoices.print', $invoice), route('sales.invoices.receipt', $invoice), route('sales.credit-notes.print', $back), route('reports.fiscal-day.print', $receipt->day)] as $url) {
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_the_day_is_closed_at_cash_up_or_by_itself(): void
    {
        $this->sell([$this->line(1, 10)]);
        $this->actingAs($this->boss)->get(route('sales.pos'))->assertInertia(fn ($page) => $page->where('fiscalState.words', 'ZIMRA: 1 waiting')->etc());
        $this->get(route('reports.cashup'))->assertInertia(fn ($page) => $page->where('fiscal.open.no', 1)->where('fiscal.open.receipts', 1)->etc());
        $this->post(route('reports.fiscal-day.close'), ['branch_id' => $this->branch->id])->assertSessionHas('success');
        $this->assertNotNull($this->device->days()->first()->closed_at);

        $this->sell([$this->line(1, 10)]);
        $fiscal = app(FiscalService::class);
        $this->travelTo('2026-12-22 21:59:00');
        $fiscal->closeIfDue($this->device);
        $this->assertSame(1, $this->device->days()->whereNull('closed_at')->count());
        $this->travelTo('2026-12-22 22:00:00');
        $fiscal->closeIfDue($this->device);
        $this->assertSame(0, $this->device->days()->whereNull('closed_at')->count());
        $this->travelTo('2026-12-22 22:30:00'); // after the hour: that day goes on until tomorrow's
        $this->sell([$this->line(1, 10)]);
        $fiscal->closeIfDue($this->device);
        $this->assertSame(1, $this->device->days()->whereNull('closed_at')->count());
        $this->travelTo('2026-12-23 22:00:00');
        $fiscal->closeIfDue($this->device);
        $this->assertSame(0, $this->device->days()->whereNull('closed_at')->count());
        $this->work();
        $this->assertSame([[], 3, 3], [$this->zimra->red, count($this->zimra->receipts), $this->zimra->dayNo]);
    }

    public function test_a_till_without_internet_cannot_be_set_up(): void
    {
        $this->actingAs($this->boss)->postJson(route('sales.offline.register'), ['name' => 'Counter'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'fiscal receipts'));
    }

    public function test_the_keys_move_with_the_shop_to_another_server(): void
    {
        $connect = app(FiscalConnect::class);
        [$keys, $here] = [$connect->keys(), app('encrypter')];
        Model::encryptUsing(new Encrypter(random_bytes(32), 'AES-256-CBC')); // the other server
        try {
            $connect->moved($keys);
            $this->sell([$this->line(1, 10)]);
            $this->zimraTakes(1);

            Model::encryptUsing(new Encrypter(random_bytes(32), 'AES-256-CBC'));
            $connect->moved([]);
            $this->assertStringContainsString('did not come with the shop', $this->device->refresh()->stopped_because);
            $this->expectException(FiscalException::class);
            $this->sell([$this->line(1, 10)]);
        } finally {
            Model::encryptUsing($here);
        }
    }
}
