<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\Expense;
use App\Models\JobCard;
use App\Models\SalesDocument;
use App\Models\Technician;
use App\Models\VehicleAdvisedWork;
use App\Services\ExpenseService;
use App\Services\JobCardService;
use App\Services\LedgerReportService;
use App\Services\TargetService;
use App\Services\WorkshopInvoiceService;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** Work by another business, an account that pays for somebody else's car, and what mechanics earn on top. */
class OutsideWorkTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private int $made = 0;

    private function job(array $with = []): JobCard
    {
        $n = ++$this->made;

        return JobCard::create($with + ['job_number' => "OUT-{$n}", 'branch_id' => $this->north->id, 'customer_id' => $this->customer->id, 'status' => 'in_progress', 'opened_by' => $this->owner->id,
            'vehicle_id' => CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => "OUT {$n} L"])->id]);
    }

    private function balance(string $account): float
    {
        return round((float) \DB::table('gl_journal_lines')->join('gl_accounts', 'gl_accounts.id', '=', 'gl_journal_lines.account_id')->where('account_code', $account)->sum(\DB::raw('debit - credit')), 2);
    }

    public function test_the_bill_goes_to_whom_we_owe_and_the_job_knows_its_cost(): void
    {
        $job = $this->job();
        $this->actingAs($this->owner)->post(route('workshop.outside.store', $job), ['description' => 'Skim discs', 'outside_by' => 'Polokwane Engineering', 'cost' => 300, 'price' => 500])->assertSessionHasNoErrors();
        $line = $job->labours()->firstOrFail();
        $this->assertSame([null, '500.00', 300.0], [$line->technician_id, $line->line_total, $job->fresh()->labourCost()]);

        $this->post(route('workshop.outside.bill', $line), ['total' => 345, 'with_vat' => true, 'paid_from' => 'later', 'reference' => 'PE-9'])->assertSessionHasNoErrors();
        $bill = Expense::firstOrFail();
        $this->assertSame(['unpaid', '300.00', '45.00', 'Polokwane Engineering', $bill->id], [$bill->status, $bill->amount_excl, $bill->vat_amount, $bill->supplier->name, $line->fresh()->expense_id]);
        $this->assertSame([300.0, -345.0, 345.0], [$this->balance(Books::OUTSIDE_WORK), $this->balance(Books::CREDITORS), $bill->supplier->apBalance()]);
        $this->post(route('workshop.outside.bill', $line), ['total' => 345, 'paid_from' => 'later'])->assertSessionHasErrors('bill'); // not twice
        $this->delete(route('workshop.jobs.labour.destroy', [$job, $line->id]))->assertSessionHasErrors('part');

        // Cancelled by mistake or not: the bill can be written down again, and the line can go.
        app(ExpenseService::class)->cancel($bill, $this->owner, 'Wrong amount');
        $this->get(route('workshop.jobs.show', $job))->assertInertia(fn (Assert $p) => $p->where('job.labours.0.bill', null)->where('job.labours.0.outside_by', 'Polokwane Engineering'));
        $this->delete(route('workshop.jobs.labour.destroy', [$job, $line->id]))->assertSessionHasNoErrors();
        $this->assertSame(0, $job->labours()->count());
        $this->assertTrue(app(LedgerReportService::class)->trialBalance(today()->toDateString())['balanced']);
    }

    public function test_it_waits_for_the_customers_yes_and_keeps_its_name_when_it_is_for_later(): void
    {
        $this->turn('workshop.estimates', true);
        $job = $this->job(['status' => 'open']);
        $this->actingAs($this->owner)->post(route('workshop.outside.store', $job), ['description' => 'Alignment', 'outside_by' => 'Tyre shop', 'price' => 400, 'cost' => 250]);
        $line = $job->allLabours()->firstOrFail();
        $this->assertFalse($line->approved);
        $this->post(route('workshop.outside.bill', $line), ['total' => 250, 'paid_from' => 'later'])->assertSessionHasErrors('bill');
        $this->assertSame(0, Expense::count());

        $this->turn('workshop.estimates', false);
        $later = VehicleAdvisedWork::create(['vehicle_id' => $job->vehicle_id, 'description' => 'Alignment', 'lines' => [['type' => 'labour', 'labour_code_id' => null, 'description' => 'Alignment', 'hours' => 1, 'rate' => 400, 'outside_by' => 'Tyre shop', 'cost' => 250]]]);
        $next = $this->job(['vehicle_id' => $job->vehicle_id]);
        $this->post(route('workshop.advised.take-up', [$next, $later]))->assertSessionHasNoErrors();
        $this->assertSame(['Tyre shop', '250.00'], [$next->labours()->first()->outside_by, $next->labours()->first()->cost]);
    }

    public function test_the_payer_gets_the_invoice_and_the_debt(): void
    {
        $fleet = Customer::create(['customer_number' => 'FL-1', 'name' => 'Limpopo Fleet', 'type' => 'fleet', 'is_active' => true, 'credit_limit' => 5000, 'needs_order_number' => true]);
        $job = $this->job();
        app(JobCardService::class)->addLabour($job, ['description' => 'Service', 'hours' => 2, 'rate' => 500]);
        $this->actingAs($this->owner)->post(route('workshop.jobs.payer', $job), ['bill_to_customer_id' => $fleet->id])->assertSessionHasNoErrors();
        app(JobCardService::class)->transition($job->fresh(), 'completed');
        $this->post(route('workshop.jobs.invoice', $job), ['payments' => []])->assertSessionHasErrors('invoice');
        $this->assertSame(0, SalesDocument::count());

        $this->post(route('workshop.jobs.payer', $job), ['bill_to_customer_id' => $fleet->id, 'order_number' => 'PO 7781'])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.invoice', $job), ['payments' => []])->assertSessionHasNoErrors();
        $invoice = SalesDocument::firstOrFail();
        $this->assertSame([$fleet->id, 'PO 7781', $job->vehicle_id, 1150.0, 0.0], [$invoice->customer_id, $invoice->order_number, $invoice->vehicle_id, $fleet->fresh()->arBalance(), $this->customer->fresh()->arBalance()]);
        $this->get(route('sales.invoices.print', $invoice))->assertOk();
        $this->post(route('workshop.jobs.payer', $job), ['order_number' => 'x'])->assertSessionHasErrors('payer');

        // The customer chosen as payer is simply the customer.
        $own = $this->job();
        $this->post(route('workshop.jobs.payer', $own), ['bill_to_customer_id' => $this->customer->id]);
        $this->assertNull($own->fresh()->bill_to_customer_id);
    }

    public function test_small_items_and_mechanics_hours_leave_outside_work_out(): void
    {
        $this->setSetting('workshop.sundries_pct', 10);
        $job = $this->job();
        app(JobCardService::class)->addLabour($job, ['description' => 'Fit', 'hours' => 1, 'rate' => 400]);
        app(JobCardService::class)->addLabour($job, ['description' => 'Skim', 'hours' => 1, 'rate' => 600, 'outside_by' => 'Engineers', 'cost' => 200]);
        $this->assertSame(40.0, app(WorkshopInvoiceService::class)->smallItems($job->fresh()));
    }

    public function test_what_a_mechanic_earns_on_top(): void
    {
        $this->travelTo(today()->startOfMonth()->addDays(14)->setTime(12, 0));
        $sipho = Technician::create(['name' => 'Sipho', 'branch_id' => $this->north->id, 'is_active' => true]);
        $thabo = Technician::create(['name' => 'Thabo', 'branch_id' => $this->north->id, 'is_active' => true]);
        foreach (['workshop.incentive_per_sold_hour' => 10, 'workshop.incentive_pct' => 5, 'workshop.incentive_target' => 1000] as $key => $value) {
            $this->setSetting($key, $value);
        }
        $done = function (Technician $who, float $hours, $when, array $with = []) {
            $job = $this->job($with + ['technician_id' => $who->id]);
            app(JobCardService::class)->addLabour($job, ['description' => 'Work', 'hours' => $hours, 'rate' => 500]);
            app(JobCardService::class)->addLabour($job, ['description' => 'Outside', 'hours' => 1, 'rate' => 9000, 'outside_by' => 'X']);
            $job->update(['status' => 'closed', 'completed_at' => $when]);

            return $job;
        };
        $first = $done($sipho, 3, now());                    // 1500: 30 for the hours, 25 for 500 above the target
        $done($sipho, 1, now()->subMonthNoOverflow());       // 500: another month, below its target: 10
        $done($thabo, 2, now(), ['comeback_of_id' => $first->id, 'no_charge_reason' => 'Same problem']);
        $rows = app(TargetService::class)->rows(now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString(), null);
        $this->assertSame([['id' => $sipho->id, 'name' => 'Sipho', 'hours' => 4.0, 'labour' => 2000.0, 'comebacks' => 1, 'earns' => 65.0]], $rows);

        $this->actingAs($this->owner)->get(route('reports.workshop.index'))->assertInertia(fn (Assert $p) => $p->where('targets', null));
        $this->turn('workshop.incentives', true);
        $this->get(route('reports.workshop.index'))->assertInertia(fn (Assert $p) => $p->where('targets.0.earns', 55));
    }
}
