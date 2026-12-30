<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Models\CashMovement;
use App\Models\CustomerNote;
use App\Models\CustomerReceipt;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\GlPeriod;
use App\Models\PaymentPromise;
use App\Models\RepeatingBill;
use App\Models\Supplier;
use App\Services\ApPaymentService;
use App\Services\ArReceiptService;
use App\Services\CashForecastService;
use App\Services\CashMovementService;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\LedgerReportService;
use App\Services\MoneyDayWork;
use App\Services\MoneyTodayService;
use App\Services\OwedToUsService;
use App\Services\PromiseService;
use App\Services\ReminderService;
use App\Services\SettingsService;
use App\Services\WeOweService;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

class MoneyCentreTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function bal(string $code, ?int $branch = null): float
    {
        return round(app(GlPostingService::class)->accountBalance($code, $branch), 2);
    }

    private function id(string $code): int
    {
        return GlAccount::where('account_code', $code)->value('id');
    }

    private function spend(array $more = [], $by = null)
    {
        return $this->actingAs($by ?? $this->owner)->post(route('finance.expenses.store'), $more + ['branch_id' => $this->north->id, 'gl_account_id' => $this->id('6800'), 'total' => 115, 'vat_amount' => 15, 'paid_from' => 'till', 'expense_date' => today()->toDateString()]);
    }

    private function cashIn(float $amount, string $to = '1110', $branch = null): void
    {
        app(CashMovementService::class)->owner('opening', ($branch ?? $this->north)->id, $amount, $this->id($to), $this->owner);
    }

    public function test_every_way_of_paying_books_the_right_accounts(): void
    {
        $this->cashIn(1000);
        $this->cashIn(1000, '1115');
        foreach (['till' => ['1110', 885.0], 'petty' => ['1115', 885.0], 'bank' => ['1120', -115.0], 'owner' => ['3150', 115.0], 'later' => ['2110', 115.0]] as $from => [$account, $after]) {
            $this->spend(['paid_from' => $from, 'payee' => 'Joe Fixit'])->assertSessionHasNoErrors();
            $this->assertSame($after, $this->bal($account), $from);
        }
        $this->assertSame(500.0, $this->bal('6800'));
        $this->assertSame(75.0, $this->bal('2220'));
        $this->assertTrue(app(LedgerReportService::class)->trialBalance(today()->toDateString())['balanced']);
        $this->assertSame('unpaid', Expense::where('paid_from', 'later')->sole()->status);
        $this->assertSame('Joe Fixit', Supplier::sole()->name);
    }

    public function test_cancelling_leaves_no_trace_in_profit_vat_or_till(): void
    {
        $this->cashIn(500);
        $this->spend();
        $expense = Expense::sole();
        $this->post(route('finance.expenses.cancel', $expense))->assertSessionHasErrors('reason');
        $this->post(route('finance.expenses.cancel', $expense), ['reason' => 'Wrong shop'])->assertSessionHas('success');
        $this->post(route('finance.expenses.cancel', $expense), ['reason' => 'Again']);

        $this->assertSame('cancelled', $expense->fresh()->status);
        $this->assertSame(500.0, $this->bal('1110'));
        $books = app(LedgerReportService::class);
        [$from, $to] = [today()->startOfMonth()->toDateString(), today()->toDateString()];
        $this->assertEqualsWithDelta(0, $books->incomeStatement($from, $to)['net_profit'], 0.001, 'a reversed journal must not count against us');
        $this->assertSame([], collect($books->trialBalance($to)['rows'])->whereIn('account_code', ['6800', '2220'])->all());
        $flow = app(MoneyTodayService::class)->flow($from, $to);
        $this->assertSame([0.0, 0.0], [$flow['in'], $flow['out']]);
    }

    public function test_the_till_of_one_branch_cannot_go_below_nothing(): void
    {
        $this->cashIn(5000, '1110', $this->south);
        $this->cashIn(100);
        $this->spend()->assertSessionHasErrors('expense');
        $this->assertSame(0, Expense::count());
        $this->spend(['total' => 100, 'vat_amount' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->bal('1110', $this->north->id));
        $this->assertSame(5000.0, $this->bal('1110', $this->south->id));
    }

    public function test_a_cashier_pays_from_the_till_only_and_asks_above_the_limit(): void
    {
        $this->cashIn(5000);
        $cashier = $this->person('Cashier');
        $manager = $this->person('Manager', null, 'boss-secret');
        $this->actingAs($cashier)->get(route('finance.expenses.create'))->assertOk()->assertInertia(fn ($p) => $p->has('places', 1)->has('suppliers', 0));
        $this->spend(['paid_from' => 'bank'], $cashier)->assertSessionHasErrors('paid_from');
        $this->spend([], $cashier)->assertRedirect(route('finance.expenses.create'));
        $this->get(route('finance.expenses.index'))->assertForbidden();
        $this->get(route('finance.expenses.show', Expense::sole()))->assertForbidden();

        $big = ['total' => 1500, 'vat_amount' => 0];
        $this->spend($big, $cashier)->assertSessionHasErrors('approver');
        $this->spend($big + ['approver_username' => $manager->username, 'approver_password' => 'wrong'], $cashier)->assertSessionHasErrors('approver');
        $this->spend($big + ['approver_username' => $manager->username, 'approver_password' => 'boss-secret'], $cashier)->assertSessionHasNoErrors();
        $this->assertSame($manager->id, Expense::latest('id')->first()->approved_by);
        $this->spend($big, $manager)->assertSessionHasNoErrors();
    }

    public function test_wrong_vat_a_missing_slip_and_a_closed_month_are_refused(): void
    {
        $this->cashIn(5000);
        $this->spend(['vat_amount' => 40])->assertSessionHasErrors('vat_amount');
        app(SettingsService::class)->set('rules.slip', true);
        $this->spend(['total' => 600, 'vat_amount' => 0])->assertSessionHasErrors('slip');
        $this->spend(['gl_account_id' => $this->id('5100')])->assertSessionHasErrors('gl_account_id');
        GlPeriod::whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->update(['status' => 'closed']);
        $this->spend()->assertSessionHasErrors('expense');
        $this->assertSame(0, Expense::count());
    }

    public function test_the_slip_is_kept_and_only_shown_to_those_who_may_see_it(): void
    {
        Storage::fake('local');
        $this->cashIn(500);
        $this->spend(['slip' => UploadedFile::fake()->create('evil.html', 5, 'text/html')])->assertSessionHasErrors('slip');
        $this->spend(['slip' => UploadedFile::fake()->create('slip.pdf', 5, 'application/pdf')])->assertSessionHasNoErrors();
        $expense = Expense::sole();
        Storage::disk('local')->assertExists($expense->slip_path);
        $this->get(route('finance.expenses.slip', $expense))->assertOk();
        $this->actingAs($this->person('Cashier'))->get(route('finance.expenses.slip', $expense))->assertForbidden();
        $this->actingAs($this->person('Branch manager', $this->south))->get(route('finance.expenses.slip', $expense))->assertForbidden();
        $this->spend(['total' => 9000, 'vat_amount' => 0, 'slip' => UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')]);
        $this->assertCount(1, Storage::disk('local')->allFiles('slips'), 'a refused expense leaves no file');
    }

    public function test_a_bill_is_owed_then_part_paid_then_settled(): void
    {
        $this->spend(['paid_from' => 'later', 'payee' => 'Landlord', 'gl_account_id' => $this->id('6100'), 'total' => 900, 'vat_amount' => 0, 'due_date' => today()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $bill = Expense::sole();
        $landlord = $bill->supplier;
        $owe = app(WeOweService::class);
        $this->assertSame([900.0, 900.0, 0.0], array_values(collect($owe->rows()->sole())->only('total', 'soon', 'late')->all()));
        $this->assertSame(900.0, $landlord->apBalance());
        $this->assertSame('bill', $this->get(route('finance.payments.supplier-lookup', ['supplier_id' => $landlord->id]))->json('open_invoices.0.kind'));

        $pay = fn (float $amount) => $this->post(route('finance.payments.store'), ['supplier_id' => $landlord->id, 'branch_id' => $this->north->id, 'payment_date' => today()->toDateString(), 'method' => 'eft', 'amount' => $amount, 'allocations' => [['expense_id' => $bill->id, 'amount' => $amount]]]);
        $pay(400)->assertSessionHasNoErrors();
        $this->assertSame('unpaid', $bill->fresh()->status);
        $this->post(route('finance.expenses.cancel', $bill), ['reason' => 'x'])->assertSessionHas('error');
        $pay(600)->assertSessionHasErrors('payment');
        app(ApPaymentService::class)->runBatch([], $this->north->id, 'eft', $this->owner->id, [$bill->id]);
        $this->assertSame('settled', $bill->fresh()->status);
        $this->assertCount(0, $owe->rows());
        $this->assertSame(0.0, $this->bal('2110'));
        $this->assertSame(0.0, $landlord->fresh()->apBalance());
        $this->assertHealthy();
        $this->get(route('finance.payments.show', $bill->allocations()->first()->payment_id))->assertOk()->assertInertia(fn ($p) => $p->where('payment.allocations.0.expense_id', $bill->id)->where('payment.allocations.0.invoice_number', $bill->expense_number));
    }

    public function test_a_bill_of_another_supplier_cannot_be_paid(): void
    {
        $this->spend(['paid_from' => 'later', 'payee' => 'Landlord', 'vat_amount' => 0]);
        $other = Supplier::create(['supplier_number' => 'S-77', 'name' => 'Other', 'payment_terms_days' => 0]);
        $this->expectException(\InvalidArgumentException::class);
        app(ApPaymentService::class)->postPayment($other, $this->north->id, 'eft', 115, [['expense_id' => Expense::sole()->id, 'amount' => 115]]);
    }

    public function test_cash_moves_between_till_bank_petty_and_owner(): void
    {
        $this->cashIn(1000);
        $this->actingAs($this->owner);
        $at = ['branch_id' => $this->north->id];
        $this->post(route('finance.takings.store'), $at + ['amount' => 600, 'bank_id' => $this->id('1120'), 'reference' => 'DEP 1'])->assertSessionHasNoErrors();
        $this->post(route('finance.takings.store'), $at + ['amount' => 600, 'bank_id' => $this->id('1120')])->assertSessionHasErrors('amount');
        $this->post(route('finance.takings.store'), $at + ['amount' => 1, 'bank_id' => $this->id('4100')])->assertSessionHasErrors('bank_id');
        $this->post(route('finance.petty-cash.top-up'), $at + ['amount' => 200, 'place_id' => $this->id('1110')])->assertSessionHasNoErrors();
        $this->post(route('finance.petty-cash.count'), $at + ['counted' => 180])->assertSessionHas('success', 'Counted: R20.00 short.');
        $this->post(route('finance.takings.count'), $at + ['counted' => 205])->assertSessionHas('success', 'Counted: R5.00 too much.');
        $this->assertSame([205.0, 180.0, 600.0, 15.0], [$this->bal('1110'), $this->bal('1115'), $this->bal('1120'), $this->bal('6950')]);

        $this->post(route('finance.owner-money.store'), $at + ['type' => 'owner_in', 'amount' => 300, 'place_id' => $this->id('1120')]);
        $this->post(route('finance.owner-money.store'), $at + ['type' => 'owner_repaid', 'amount' => 400, 'place_id' => $this->id('1120')])->assertSessionHasErrors('amount');
        $this->post(route('finance.owner-money.store'), $at + ['type' => 'owner_repaid', 'amount' => 100, 'place_id' => $this->id('1120')])->assertSessionHasNoErrors();
        $this->post(route('finance.owner-money.store'), $at + ['type' => 'owner_out', 'amount' => 50, 'place_id' => $this->id('1110')])->assertSessionHasNoErrors();
        $this->assertSame([200.0, 50.0, 155.0], [$this->bal('3150'), $this->bal('3400'), $this->bal('1110')]);

        $this->post(route('finance.cash-movements.cancel', CashMovement::where('type', 'owner_out')->sole()));
        $this->assertSame([0.0, 205.0], [$this->bal('3400'), $this->bal('1110')]);
        $this->assertTrue(app(LedgerReportService::class)->balanceSheet(today()->toDateString())['balanced']);
        foreach (['finance.takings.index', 'finance.petty-cash.index', 'finance.owner-money.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->actingAs($this->person('Branch manager'))->get(route('finance.owner-money.index'))->assertForbidden();
    }

    public function test_who_owes_us_agrees_with_the_books_and_credit_pays_the_oldest(): void
    {
        $old = $this->sale($this->north, 2, 'account');
        $old->update(['document_date' => today()->subDays(75)]);
        $this->sale($this->south, 1, 'account');
        $row = app(OwedToUsService::class)->rows()->sole();
        $this->assertSame([345.0, 230.0, 230.0, 115.0, 45], [$row['total'], $row['late'], $row['b60'], $row['current'], $row['days_late']]);
        $this->assertSame($this->customer->arBalance(), $row['total']);
        $this->assertSame(115.0, app(OwedToUsService::class)->rows($this->south->id)->sole()['total']);

        app(ArReceiptService::class)->postReceipt($this->customer, $this->north->id, 'eft', 200); // not said for which invoice
        $row = app(OwedToUsService::class)->rows()->sole();
        $this->assertSame([145.0, 30.0], [$row['total'], $row['late']]);
        $this->assertSame($this->customer->arBalance(), $row['total']);
        foreach (['late' => 1, 'over' => 0, 'promised' => 0, 'quiet' => 1] as $show => $n) {
            $this->actingAs($this->owner)->get(route('finance.owed-to-us.index', ['show' => $show]))->assertInertia(fn ($p) => $p->has('customers.data', $n));
        }
    }

    public function test_promises_are_kept_part_kept_or_broken_by_the_money_that_came(): void
    {
        $this->sale($this->north, 5, 'account');
        $say = fn (float $amount) => app(PromiseService::class)->record($this->customer, $amount, today()->addDay()->toDateString(), $this->owner);
        $pay = fn (float $amount) => app(ArReceiptService::class)->postReceipt($this->customer, $this->north->id, 'eft', $amount);
        $pay(50); // before the promise: does not count
        $first = $say(100);
        $kept = $say(100);
        $this->assertSame('replaced', $first->fresh()->status);
        $pay(100);
        $this->assertSame('kept', $kept->fresh()->status);
        $part = $say(100);
        $pay(40);
        $this->assertSame('open', $part->fresh()->status);
        $this->travel(2)->days();
        app(MoneyDayWork::class)->morning();
        $this->assertSame('part_kept', $part->fresh()->status);
        $broken = $say(100);
        $this->travel(2)->days();
        $this->assertSame(1, app(MoneyDayWork::class)->morning()['broken']);
        $this->assertSame('broken', $broken->fresh()->status);
        $this->actingAs($this->owner)->post(route('finance.owed-to-us.promise', $this->customer), ['amount' => 10, 'promised_for' => today()->subDay()->toDateString()])->assertSessionHasErrors('promised_for');
    }

    public function test_a_reminder_is_written_for_the_person_to_send_and_noted(): void
    {
        Mail::fake();
        $this->sale($this->north, 1, 'account');
        $this->actingAs($this->owner);
        $texts = $this->get(route('finance.owed-to-us.reminder', $this->customer))->json('tones');
        $this->assertStringContainsString('Account Customer', $texts[0]['text']);
        $this->assertStringContainsString('115.00', $texts[0]['text']);
        $this->assertStringNotContainsString('{', implode(array_column($texts, 'text')));
        $link = $this->postJson(route('finance.owed-to-us.remind', $this->customer), ['channel' => 'whatsapp', 'tone' => 'friendly', 'text' => 'Hello & thanks'])->json('link');
        $this->assertSame('https://wa.me/27821112222?text=Hello%20%26%20thanks', $link);
        $this->postJson(route('finance.owed-to-us.remind', $this->customer), ['channel' => 'email', 'tone' => 'firm', 'text' => 'x'])->assertStatus(422);
        $this->assertSame(1, CustomerNote::count());
        $this->assertNull(app(ReminderService::class)->whatsapp('12', 'x'));
        Mail::assertNothingQueued();
    }

    public function test_statements_go_to_those_with_an_address_and_the_rest_are_listed(): void
    {
        Mail::fake();
        $this->sale($this->north, 1, 'account');
        $this->actingAs($this->owner)->post(route('finance.statements.run'))->assertSessionHas('statements_left', [['id' => $this->customer->id, 'name' => 'Account Customer', 'phone' => '0821112222']]);
        Mail::assertNothingQueued();
        $this->customer->update(['email' => 'a@example.test']);
        $this->post(route('finance.statements.run'));
        Mail::assertQueued(DocumentMail::class, fn (DocumentMail $m) => str_starts_with(base64_decode($m->pdfBase64), '%PDF') && json_encode(serialize($m)) !== false);
    }

    public function test_repeating_bills_remind_and_move_on(): void
    {
        $this->travelTo(today()->setDate(2026, 12, 29));
        $this->actingAs($this->owner)->post(route('finance.repeating-bills.store'), ['name' => 'Rent', 'branch_id' => $this->north->id, 'gl_account_id' => $this->id('6100'), 'payee' => 'Landlord', 'usual_amount' => 500, 'day_of_month' => 31])->assertSessionHasNoErrors();
        $rent = RepeatingBill::sole();
        $this->assertSame('2026-12-31', $rent->next_due->toDateString());
        $this->assertStringContainsString('Rent is due in 2 days', collect(app(MoneyTodayService::class)->doToday($this->owner, null))->pluck('text')->join('|'));
        $this->get(route('finance.expenses.create', ['repeating' => $rent->id]))->assertInertia(fn ($p) => $p->where('start.total', 500)->where('start.payee', 'Landlord'));
        $this->spend(['paid_from' => 'bank', 'total' => 510, 'vat_amount' => 0, 'gl_account_id' => $this->id('6100'), 'repeating_bill_id' => $rent->id])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-31', $rent->fresh()->next_due->toDateString());
        $this->assertSame('2027-02-28', $rent->fresh()->dateAfter($rent->fresh()->next_due)->toDateString());
        $this->post(route('finance.repeating-bills.skip', $rent));
        $this->assertSame('2027-02-28', $rent->fresh()->next_due->toDateString());
        $this->assertSame('2027-03-31', $rent->dateAfter($rent->fresh()->next_due)->toDateString());
    }

    public function test_money_today_equals_the_books(): void
    {
        $this->cashIn(1000);
        $this->sale($this->north, 2);                 // 230 cash
        $this->sale($this->south, 1, 'card');         // 115 bank
        $this->sale($this->north, 1, 'account');      // owed
        $this->spend(['gl_account_id' => $this->id('6200'), 'total' => 80, 'vat_amount' => 0]);
        $this->spend(['paid_from' => 'later', 'payee' => 'Landlord', 'gl_account_id' => $this->id('6100'), 'total' => 300, 'vat_amount' => 0]);
        app(CashMovementService::class)->bankTakings($this->north->id, 500, $this->id('1120'), $this->owner);

        $this->actingAs($this->owner)->get(route('finance.today', ['branch_id' => 'all']))->assertOk()->assertInertia(fn ($p) => $p
            ->where('have.till', fn ($v) => (float) $v === $this->bal('1110'))->where('have.banks.0.balance', fn ($v) => (float) $v === 615.0)
            ->where('owed.total', fn ($v) => (float) $v === $this->bal('1210'))->where('owe.total', fn ($v) => (float) $v === $this->bal('2110'))
            ->where('month.in', fn ($v) => (float) $v === 345.0)->where('month.out', fn ($v) => (float) $v === 80.0)->where('month.went.0.label', 'Fuel'));
        $branch = $this->person('Branch manager');
        $this->actingAs($branch)->get(route('finance.today'))->assertOk()->assertInertia(fn ($p) => $p->where('have.banks', null)->where('forecast', null)->where('month.in', fn ($v) => (float) $v === 230.0));

        $books = app(LedgerReportService::class)->incomeStatement(today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString());
        $this->assertSame(round(collect($books['expenses'])->where('category', 'operating')->sum('amount'), 2), app(MoneyTodayService::class)->kinds(today())['totals']['month']);
        $this->actingAs($this->owner)->get(route('finance.reports.expenses'))->assertOk();
        $this->get(route('finance.reports.expenses', ['format' => 'csv']))->assertOk();
    }

    public function test_the_forecast_finds_the_lowest_day(): void
    {
        $this->cashIn(1000, '1120');
        $this->sale($this->north, 4, 'account'); // 460, due in 30 days
        app(PromiseService::class)->record($this->customer, 200, today()->addDays(10)->toDateString(), $this->owner);
        $this->spend(['paid_from' => 'later', 'payee' => 'Landlord', 'gl_account_id' => $this->id('6100'), 'total' => 700, 'vat_amount' => 0, 'due_date' => today()->addDays(5)->toDateString()]);
        RepeatingBill::create(['name' => 'Fees', 'branch_id' => $this->north->id, 'gl_account_id' => $this->id('6500'), 'usual_amount' => 250, 'day_of_month' => today()->addDays(8)->day, 'next_due' => today()->addDays(8)]);
        $f = app(CashForecastService::class)->next30();
        $this->assertSame([1000.0, 460.0, 950.0], [$f['start'], $f['in'], $f['out']]);
        $this->assertSame(['amount' => 50.0, 'date' => today()->addDays(8)->toDateString()], $f['lowest']);
        $this->assertSame(510.0, end($f['days'])['balance']);
    }

    public function test_the_day_in_short_is_sent_once_when_it_is_time(): void
    {
        Mail::fake();
        app(SettingsService::class)->set('money.daily_summary_to', 'boss@example.test');
        $this->travelTo(today()->setTime(9, 0));
        $this->assertFalse(app(MoneyDayWork::class)->summary());
        $this->travelTo(today()->setTime(18, 5));
        $this->artisan('money:work', ['--summary' => true])->assertSuccessful();
        $this->artisan('money:work', ['--summary' => true])->assertSuccessful();
        Mail::assertQueuedCount(1);
    }

    public function test_kinds_can_be_added_renamed_and_hidden_and_the_seeder_respects_it(): void
    {
        $this->actingAs($this->owner)->post(route('finance.expense-kinds.store'), ['label' => 'Tea and coffee', 'vat' => true])->assertSessionHasNoErrors();
        $this->post(route('finance.expense-kinds.store'), ['label' => 'Rent'])->assertSessionHasErrors('label');
        $rent = GlAccount::find($this->id('6100'));
        $this->patch(route('finance.expense-kinds.update', $rent), ['label' => 'Shop rent', 'vat' => true, 'shown' => false]);
        $this->patch(route('finance.expense-kinds.update', $this->id('5100')), ['label' => 'x'])->assertNotFound();
        app(ChartOfAccountsSeeder::class)->moneyCentre();
        $this->assertSame(['Shop rent', false], [$rent->fresh()->plain_name, $rent->fresh()->show_in_expenses]);
        $this->assertTrue(GlAccount::expenseKinds()->where('plain_name', 'Tea and coffee')->exists());
        $this->get(route('finance.expense-kinds.index'))->assertOk();
    }

    public function test_the_lists_open_and_download(): void
    {
        $this->cashIn(500);
        $this->sale($this->north, 1, 'account');
        $this->spend();
        $this->spend(['paid_from' => 'later', 'payee' => 'Landlord', 'vat_amount' => 0]);
        foreach (['finance.expenses.index', 'finance.expenses.create', 'finance.we-owe.index', 'finance.owed-to-us.index', 'finance.repeating-bills.index', 'finance.payment-run.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        foreach (['finance.expenses.export', 'finance.we-owe.export', 'finance.owed-to-us.export'] as $list) {
            $this->get(route($list, ['format' => 'csv']))->assertOk();
        }
        $this->assertSame(1, PaymentPromise::count() + 1);
        $this->assertSame(0, CustomerReceipt::count());
    }

    private function assertHealthy(): void
    {
        $bad = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->reject(fn ($r) => $r['key'] === 'stock_gl');
        $this->assertSame([], $bad->all());
    }
}
