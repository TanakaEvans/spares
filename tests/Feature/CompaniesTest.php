<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\GlJournal;
use App\Models\GlPeriod;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SystemRoute;
use App\Services\ApPaymentService;
use App\Services\ArReceiptService;
use App\Services\BranchContext;
use App\Services\BranchService;
use App\Services\Companies;
use App\Services\CompanyService;
use App\Services\DocumentIdentityService;
use App\Services\FinancialYearService;
use App\Services\GlPostingService;
use App\Services\GroupReportService;
use App\Services\Health\HealthCheckRunner;
use App\Services\StatementService;
use App\Services\StockMovementService;
use App\Services\VatReturnService;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Two companies of one owner (docs/modules/10-system-administration/10.14-companies.md). */
class CompaniesTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice {
        setUp as office;
    }

    private Company $sister;

    private Branch $east;

    protected function setUp(): void
    {
        $this->office();
        $this->actingAs($this->owner);
        $this->sister = app(CompanyService::class)->add(['name' => 'East Auto (Pty) Ltd', 'short_code' => 'east', 'vat_number' => '4999999999', 'year_starts' => 7]);
        $this->east = app(BranchService::class)->open(['name' => 'East shop', 'code' => 'EAS-01', 'does' => 'spares', 'company_id' => $this->sister->id], $this->owner);
    }

    private function move(float $qty, bool $receive = true): StockTransfer
    {
        $moves = app(StockMovementService::class);
        $transfer = $moves->createTransfer($this->north->id, $this->east->id, [['part_id' => $this->part->id, 'qty' => $qty]], null, $this->owner->id);
        $moves->dispatchTransfer($transfer, $this->owner->id);

        return ($receive ? $moves->receiveTransfer($transfer->fresh(), $this->owner->id) : $transfer)->fresh('lines');
    }

    public function test_each_company_has_its_own_numbers_name_and_months(): void
    {
        $ours = $this->sale($this->north, 1);
        $this->move(5);
        $theirs = $this->sale($this->east, 1);

        $this->assertStringStartsWith('INV-', $ours->document_number);
        $this->assertStringStartsWith('EAST-INV-', $theirs->document_number);
        $this->assertStringEndsWith('-0001', $theirs->document_number);
        $this->assertStringStartsWith('EAST-JNL-', GlJournal::find($theirs->gl_journal_id)->journal_number);
        $this->assertSame('East Auto (Pty) Ltd', app(DocumentIdentityService::class)->for($this->east)['name']);
        $this->assertSame('4999999999', app(DocumentIdentityService::class)->for($this->east->id)['vat_number']);
        $this->assertNotSame('East Auto (Pty) Ltd', app(DocumentIdentityService::class)->for($this->north)['name']);

        // They close this month; we go on.
        $month = app(FinancialYearService::class)->periodFor(now(), $this->sister->id);
        $this->assertSame($this->sister->id, $month->year->company_id);
        $this->assertSame(7, $month->year->start_date->month);
        $month->update(['status' => 'closed']);
        $this->sale($this->north, 1);
        $this->expectException(ClosedPeriodException::class);
        $this->sale($this->east, 1);
    }

    public function test_a_move_to_a_sister_is_a_sale_and_a_purchase(): void
    {
        $this->setSetting('companies.transfer_markup_pct', 10);
        $transfer = $this->move(10);
        $gl = app(GlPostingService::class);

        $invoice = SalesDocument::findOrFail($transfer->sales_document_id);
        $this->assertEqualsWithDelta(44, $transfer->lines[0]->price, 0.001);
        $this->assertEqualsWithDelta(440, $invoice->subtotal_excl, 0.001);
        $this->assertEqualsWithDelta(66, $invoice->vat_amount, 0.001);
        $this->assertSame($this->sister->id, $invoice->customer->sister_company_id);
        $this->assertSame('received', PurchaseOrder::findOrFail($transfer->purchase_order_id)->status);
        $this->assertSame($invoice->document_number, SupplierInvoice::latest('id')->value('supplier_ref'));

        $this->assertEqualsWithDelta(506, $gl->accountBalance(Books::DEBTORS, $this->north->id), 0.001);
        $this->assertEqualsWithDelta(506, $gl->accountBalance(Books::CREDITORS, $this->east->id), 0.001);
        $this->assertEqualsWithDelta(440, $gl->accountBalance(Books::STOCK, $this->east->id), 0.001);
        $this->assertEqualsWithDelta(44, StockLevel::where('branch_id', $this->east->id)->value('average_cost'), 0.001);
        $this->assertEqualsWithDelta(40, StockLevel::where('branch_id', $this->north->id)->value('qty_on_hand'), 0.001);
        $this->assertSame([], collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->whereIn('key', ['ar_control', 'ap_control', 'trial_balance', 'stock_integrity', 'journals_balanced', 'sisters_agree', 'open_period'])->where('status', '!=', 'ok')->pluck('message')->all());

        // Within one company nothing is sold.
        $moves = app(StockMovementService::class);
        $inside = $moves->dispatchTransfer($moves->createTransfer($this->north->id, $this->south->id, [['part_id' => $this->part->id, 'qty' => 1]], null, $this->owner->id), $this->owner->id);
        $this->assertNull($inside->sales_document_id);
    }

    public function test_the_group_report_takes_out_what_they_did_between_them(): void
    {
        $this->setSetting('companies.transfer_markup_pct', 25); // cost 40, price 50
        $this->move(10);
        $this->sale($this->east, 4); // at 100
        $this->sale($this->north, 1);
        $report = fn () => app(GroupReportService::class)->for(today()->startOfMonth()->toDateString(), today()->toDateString());

        $r = $report();
        $this->assertEqualsWithDelta(500, $r['why']['sold'], 0.001);
        $this->assertEqualsWithDelta(500, $r['group']['income'], 0.001); // five parts at 100 to real customers
        $this->assertEqualsWithDelta(200, $r['group']['costs'], 0.001); // five parts that cost the group 40
        $this->assertEqualsWithDelta(300, $r['group']['profit'], 0.001);
        $this->assertEqualsWithDelta(60, $r['why']['profit_on_shelf'], 0.001); // six left, 10 each
        $this->assertEqualsWithDelta(0, $r['difference'], 0.001);
        $this->assertTrue($r['balances']);

        // On the way: sold by us, not yet bought by them.
        $this->move(2, receive: false);
        $r = $report();
        $this->assertEqualsWithDelta(300, $r['group']['profit'], 0.001);
        $this->assertEqualsWithDelta(80, $r['why']['way_cost'], 0.001);
        $this->assertEqualsWithDelta(15, $r['why']['way_vat'], 0.001);
        $this->assertEqualsWithDelta(0, $r['difference'], 0.001);
        $this->assertTrue($r['balances']);

        $this->get(route('reports.group'))->assertOk()->assertInertia(fn ($p) => $p->component('Reports/Group')->has('report.companies', 2));
    }

    public function test_money_of_one_company_never_pays_for_the_other(): void
    {
        $this->move(5);
        $theirs = $this->sale($this->east, 1, 'account');
        $ours = $this->sale($this->north, 1, 'account');
        $ar = app(ArReceiptService::class);

        $this->assertSame([$ours->id], array_column($ar->openInvoices($this->customer, app(Companies::class)->around($this->north->id)), 'id'));
        $this->get(route('finance.receipts.customer-lookup', ['customer_id' => $this->customer->id, 'branch_id' => $this->east->id]))->assertJsonPath('open_invoices.0.id', $theirs->id)->assertJsonCount(1, 'open_invoices');
        try {
            $ar->postReceipt($this->customer, $this->north->id, 'eft', 115, [['document_id' => $theirs->id, 'amount' => 115]]);
            $this->fail('Paid the other company.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('another company', $e->getMessage());
        }

        // A statement is of one company.
        $this->assertSame([$ours->document_number], app(StatementService::class)->rows($this->customer)->pluck('ref')->all());
        $this->post(route('branch.switch'), ['to' => $this->east->id]);
        $this->assertSame([$theirs->document_number], app(StatementService::class)->rows($this->customer)->pluck('ref')->all());

        // They pay us for the goods.
        $bill = SupplierInvoice::latest('id')->first();
        $this->expectExceptionMessage('another company');
        app(ApPaymentService::class)->postPayment($bill->supplier, $this->north->id, 'eft', 10, [['supplier_invoice_id' => $bill->id, 'amount' => 10]]);
    }

    public function test_vat_returns_are_of_one_company(): void
    {
        $this->move(5);
        $this->sale($this->north, 2);
        $this->sale($this->east, 1);
        $vat = fn () => app(VatReturnService::class)->compute(today()->startOfMonth()->toDateString(), today()->toDateString());

        $this->assertEqualsWithDelta(60, $vat()['output_vat'], 0.001); // two sales of 15 and 30 on the goods for the sister
        $this->post(route('branch.switch'), ['to' => $this->east->id]);
        $this->assertEqualsWithDelta(15, $vat()['output_vat'], 0.001);
        $this->assertEqualsWithDelta(30, $vat()['input_vat'], 0.001);
        $this->assertSame($this->sister->id, app(VatReturnService::class)->generate(today()->startOfMonth()->toDateString(), today()->toDateString())->company_id);
        $this->post(route('branch.switch'), ['to' => $this->north->id]);
        $this->get(route('finance.vat.index'))->assertInertia(fn ($p) => $p->has('returns.data', 0));
    }

    public function test_who_sees_which_company(): void
    {
        $this->move(5);
        $theirs = $this->sale($this->east, 1);
        $manager = $this->person('Manager', $this->east);
        Role::where('name', 'Manager')->first()->systemRoutes()->detach(SystemRoute::where('name', 'company.all')->value('id'));
        $ours = $this->sale($this->north, 1);

        $this->actingAs($manager);
        $context = app(BranchContext::class);
        $context->forget();
        $this->assertFalse($context->mayAll());
        $this->assertTrue($context->mayTogether());
        $this->assertSame([$this->east->id], $context->reachable());
        $this->get(route('sales.invoices.show', $theirs))->assertOk();
        $this->get(route('sales.invoices.show', $ours))->assertForbidden();
        $this->post(route('branch.all'));
        $this->get(route('sales.invoices.index'))->assertInertia(fn ($p) => $p->has('invoices.data', 1));
        $this->post(route('branch.company'), ['to' => $this->north->company_id])->assertForbidden();
        $this->get(route('reports.group'))->assertForbidden();

        // The owner looks at one whole company.
        $this->actingAs($this->owner);
        $this->post(route('branch.company'), ['to' => $this->north->company_id])->assertRedirect();
        $this->assertSame($this->north->id, app(BranchContext::class)->current()->id);
        $this->get(route('sales.invoices.index'))->assertInertia(fn ($p) => $p->where('branchBar.company', $this->north->company_id)->has('branchBar.companies', 2)->has('invoices.data', 2)); // our sale and the one to the sister
        $this->get(route('finance.reports.balance-sheet'))->assertOk();
        $this->get(route('finance.today'))->assertOk();
        $this->get(route('my-business.overview'))->assertOk();
    }

    public function test_adding_a_company_on_the_screen(): void
    {
        $this->post(route('admin.companies.store'), ['name' => 'North West Tyres', 'year_starts' => 3])->assertSessionHasNoErrors();
        $new = Company::where('name', 'North West Tyres')->firstOrFail();
        $this->assertSame('NWT', $new->short_code);
        $this->assertSame(12, GlPeriod::whereHas('year', fn ($q) => $q->where('company_id', $new->id))->count());
        $this->get(route('admin.companies.show', $new))->assertOk();
        $this->patch(route('admin.companies.update', $this->sister), ['name' => 'East Auto Group', 'short_code' => 'XXX'])->assertSessionHasNoErrors();
        $this->assertSame('EAST', $this->sister->fresh()->short_code);
        $this->get(route('admin.companies.index'))->assertInertia(fn ($p) => $p->has('companyList', 3));
        $this->assertSame(0, Customer::whereNotNull('sister_company_id')->count() + Supplier::whereNotNull('sister_company_id')->count());
    }
}
