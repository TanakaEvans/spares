<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\GlJournalLine;
use App\Models\JobCard;
use App\Models\JobCardDeposit;
use App\Models\JobCardEstimate;
use App\Models\LabourCode;
use App\Models\Part;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\VehicleAdvisedWork;
use App\Services\CashupService;
use App\Services\Health\HealthCheckRunner;
use App\Services\OwnerOverviewService;
use App\Services\StockLedgerService;
use App\Support\Books;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Nothing is taken from the shelf, done or charged before the customer said yes. */
class EstimateApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Branch $branch;

    private Customer $customer;

    private CustomerVehicle $car;

    private Part $pads;

    private JobCard $job;

    protected function setUp(): void
    {
        parent::setUp();
        (new CurrencySeeder)->run();
        (new ChartOfAccountsSeeder)->run();
        (new FinancialPeriodSeeder)->run();
        (new NumberSequenceSeeder)->run();
        $role = Role::create(['name' => 'Superuser', 'description' => 'Superuser']);
        $this->user = User::factory()->create(['password_changed_at' => now()]);
        $this->user->roles()->attach($role->id);
        $this->branch = Branch::factory()->create();
        $this->customer = Customer::create(['customer_number' => 'C1', 'type' => 'business', 'name' => 'Lerato K', 'phone' => '0820000000', 'payment_terms_days' => 30, 'credit_limit' => 90000]);
        $this->car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'DKR 1 L']);
        $this->pads = Part::factory()->create(['part_number' => 'BP1', 'description' => 'Brake pads']);
        $this->actingAs($this->user);
        $this->setSetting('feature.workshop.estimates', true);
        app(StockLedgerService::class)->post($this->pads->id, $this->branch, 'OPENING_BALANCE', 10, 100, 'Test', 1);
        $this->job = $this->newJob();
    }

    private function newJob(): JobCard
    {
        $this->post(route('workshop.jobs.store'), ['branch_id' => $this->branch->id, 'vehicle_id' => $this->car->id, 'reported_fault' => 'Brakes'])->assertSessionHasNoErrors();

        return JobCard::latest('id')->firstOrFail();
    }

    private function part(float $qty = 2, array $more = []): TestResponse
    {
        return $this->post(route('workshop.jobs.parts.store', $this->job), $more + ['part_id' => $this->pads->id, 'qty' => $qty, 'unit_price' => 250])->assertSessionHasNoErrors();
    }

    private function labour(float $hours = 1, array $more = []): TestResponse
    {
        return $this->post(route('workshop.jobs.labour.store', $this->job), $more + ['description' => "Work {$hours}", 'hours' => $hours, 'rate' => 400])->assertSessionHasNoErrors();
    }

    private function estimate(string $kind = 'first'): JobCardEstimate
    {
        return JobCardEstimate::where('job_card_id', $this->job->id)->where('kind', $kind)->latest('id')->firstOrFail();
    }

    private function answer(JobCardEstimate $e, array $yes, array $more = []): TestResponse
    {
        return $this->post(route('workshop.estimates.answer', $e), $more + ['yes' => $yes, 'name' => 'Lerato', 'via' => 'phone']);
    }

    /** @return list<string> */
    private function keys(JobCardEstimate $e): array
    {
        return array_column(collect($this->get(route('workshop.jobs.show', $this->job))->viewData('page')['props']['estimates']['list'])->firstWhere('id', $e->id)['groups'], 'key');
    }

    private function move(string $to): TestResponse
    {
        return $this->post(route('workshop.jobs.transition', $this->job), ['status' => $to]);
    }

    private function level(): StockLevel
    {
        return StockLevel::where('part_id', $this->pads->id)->firstOrFail();
    }

    private function assertAllGreen(): void
    {
        $red = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->map(fn ($r) => $r['label'].': '.$r['message'])
            ->reject(fn ($m) => str_contains($m, '1310') || str_contains($m, 'tock value'))->values()->all(); // the test's opening stock has no journal
        $this->assertSame([], $red);
    }

    public function test_estimate_sent_agreed_done_and_invoiced(): void
    {
        $this->part();
        $this->labour();
        $this->assertSame(10.0, (float) $this->level()->qty_available, 'an estimate keeps nothing from the shelf');
        $this->assertSame(0, $this->job->parts()->count() + $this->job->labours()->count());
        $this->move('in_progress')->assertSessionHasErrors('status');

        $e = $this->estimate();
        $this->get(route('workshop.jobs.show', $this->job))->assertInertia(fn (Assert $p) => $p->where('estimates.list.0.total', 1035)->where('job.invoice_total', 0)
            ->where('estimates.list.0.whatsapp', fn ($w) => str_contains(rawurldecode($w), '1 035.00') && str_contains(rawurldecode($w), 'DKR 1 L')));
        $this->get(route('workshop.estimates.print', $e))->assertOk();
        $this->post(route('workshop.estimates.send', $e), ['via' => 'whatsapp'])->assertSessionHasNoErrors();
        $this->assertSame(['estimate_sent', 'sent', 1035.0], [$this->job->fresh()->status, $e->fresh()->status, (float) $e->fresh()->total_incl]);
        $this->get(route('workshop.board'))->assertInertia(fn (Assert $p) => $p->has('board.customer', 1));

        $this->answer($e, $this->keys($e))->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'approved'], [$this->job->fresh()->status, $e->fresh()->status]);
        $this->assertSame([10.0, 8.0], [(float) $this->level()->qty_on_hand, (float) $this->level()->qty_available], 'kept aside, not taken yet');
        $this->answer($e, [])->assertSessionHasErrors('estimate');

        $this->move('in_progress')->assertSessionHasNoErrors();
        $this->assertSame([8.0, 8.0], [(float) $this->level()->qty_on_hand, (float) $this->level()->qty_available], 'taken when the work starts');
        $this->move('completed')->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.invoice', $this->job), ['payments' => [['method' => 'eft', 'amount' => 1035]]])->assertSessionHasNoErrors();
        $this->assertSame(1035.0, (float) SalesDocument::firstOrFail()->total_incl);
        $this->assertAllGreen();
    }

    public function test_a_sent_estimate_that_changes_must_be_sent_again(): void
    {
        $this->labour();
        $e = $this->estimate();
        $this->post(route('workshop.estimates.send', $e), ['via' => 'print']);
        $this->part();
        $this->assertSame(['draft', 'open'], [$e->fresh()->status, $this->job->fresh()->status]);
        $line = $e->parts()->firstOrFail();
        $this->delete(route('workshop.estimates.line', [$e, 'part', $line->id]))->assertSessionHasNoErrors();
        $this->delete(route('workshop.estimates.line', [$e, 'labour', $e->labours()->value('id')]))->assertSessionHasNoErrors();
        $this->assertNull($e->fresh(), 'an empty estimate disappears');
    }

    public function test_only_what_the_customer_wants_is_done_and_the_rest_is_remembered(): void
    {
        $this->labour();
        $this->part();
        $e = $this->estimate();
        $labour = collect($this->keys($e))->first(fn ($k) => $k[0] === 'l');
        $this->answer($e, [$labour], ['advise' => ['description' => 'Front brake pads', 'priority' => 'safety']])->assertSessionHasNoErrors();
        $this->assertSame(['part_approved', 460.0], [$e->fresh()->status, (float) $e->fresh()->approved_incl]);
        $this->assertSame(10.0, (float) $this->level()->qty_available);
        $this->move('in_progress');
        $this->move('completed')->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $this->job))->assertInertia(fn (Assert $p) => $p->where('job.invoice_total', 460)->where('job.costing.parts_billed', 0));

        // The next visit: the same work at the same price, waiting for a yes again.
        $work = VehicleAdvisedWork::firstOrFail();
        $this->assertSame(['Front brake pads', 'safety', 575.0], [$work->description, $work->priority, (float) $work->amount_incl]);
        $this->get(route('workshop.vehicles.show', $this->car))->assertInertia(fn (Assert $p) => $p->has('advised', 1));
        $this->job = $this->newJob();
        $this->post(route('workshop.advised.take-up', [$this->job, $work]))->assertSessionHasNoErrors();
        $this->assertSame([$this->pads->id, 'estimate'], [$this->estimate()->parts()->value('part_id'), $this->estimate()->parts()->value('status')]);
        $this->assertSame(['done', $this->job->id], [$work->fresh()->status, $work->fresh()->done_job_id]);
        $this->post(route('workshop.advised.take-up', [$this->job, $work]))->assertSessionHasErrors('advise');
    }

    public function test_extra_work_above_the_agreed_price_waits_for_the_customer(): void
    {
        $this->labour(2); // 920 with VAT; 10% more may be done without asking
        $this->answer($this->estimate(), $this->keys($this->estimate()));
        $this->move('in_progress');
        $this->labour(0.2);
        $this->assertSame(2, $this->job->labours()->count(), 'a small extra needs no question');

        $this->part()->assertSessionHas('warning');
        $extra = $this->estimate('extra');
        $this->assertSame(10.0, (float) $this->level()->qty_on_hand);
        $this->move('completed')->assertSessionHasErrors('status');
        $this->post(route('workshop.estimates.send', $extra), ['via' => 'print']);
        $this->assertSame('awaiting_customer', $this->job->fresh()->status);
        $this->answer($extra, $this->keys($extra))->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $this->job->fresh()->status);
        $this->assertSame(8.0, (float) $this->level()->qty_on_hand, 'the job is running: the part is taken at once');
        $this->move('completed')->assertSessionHasNoErrors();
    }

    public function test_a_small_job_on_a_word_and_the_mechanic_who_wants_to_ask(): void
    {
        $this->labour();
        $this->post(route('workshop.estimates.agreed', $this->job), ['name' => 'Lerato', 'limit' => 100])->assertSessionHasErrors('limit');
        $this->post(route('workshop.estimates.agreed', $this->job), ['name' => 'Lerato', 'limit' => 600])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 1, 0], [$this->job->fresh()->status, $this->job->labours()->count(), JobCardEstimate::count()]);
        $this->move('in_progress')->assertSessionHasNoErrors();
        $this->labour(0.1, ['ask' => true])->assertSessionHas('warning');
        $this->assertSame(1, $this->estimate('extra')->labours()->count());
        $this->part(1);
        $this->assertSame(1, $this->estimate('extra')->parts()->count(), 'above 600');
        $this->post(route('workshop.parts.bought', $this->job), ['description' => 'Hose', 'qty' => 1, 'supplier' => 'Corner', 'total' => 900, 'with_vat' => true, 'paid_from' => 'bank'])->assertSessionHasErrors('total');
    }

    public function test_the_customer_says_no(): void
    {
        LabourCode::create(['code' => 'INSP', 'description' => 'Inspection', 'standard_hours' => 0.5, 'default_rate' => 400, 'is_active' => true]);
        $this->part();
        $this->answer($this->estimate(), [])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'declined'], [$this->job->fresh()->status, $this->estimate()->status]);

        $this->setSetting('workshop.inspection_fee_code', 'INSP');
        $this->job = $this->newJob();
        $this->part();
        $this->answer($this->estimate(), [], ['inspection_fee' => true])->assertSessionHasNoErrors();
        $this->assertSame('completed', $this->job->fresh()->status);
        $this->get(route('workshop.jobs.show', $this->job))->assertInertia(fn (Assert $p) => $p->where('job.invoice_total', 230));
        $this->assertSame(10.0, (float) $this->level()->qty_available);
    }

    public function test_a_part_that_is_on_no_list_is_bought_after_the_yes(): void
    {
        $this->post(route('workshop.estimates.part', $this->job), ['description' => 'Water pump', 'qty' => 1, 'unit_price' => 700])->assertSessionHasNoErrors();
        $this->answer($this->estimate(), $this->keys($this->estimate()));
        $this->move('in_progress')->assertSessionHasNoErrors();
        $line = $this->job->parts()->firstOrFail();
        $this->post(route('workshop.jobs.parts.issue', [$this->job, $line]))->assertSessionHasErrors('part');
        $this->get(route('workshop.parts.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('lines', 1)->where('lines.0.part_number', null));
        $this->post(route('workshop.parts.bought', $this->job), ['line_id' => $line->id, 'qty' => 1, 'supplier' => 'Corner Spares', 'total' => 575, 'with_vat' => true, 'paid_from' => 'bank'])->assertSessionHasNoErrors();
        $line->refresh();
        $this->assertSame(['issued', 700.0, 'Water pump'], [$line->status, (float) $line->unit_price, $line->part->description]);
        $this->move('completed')->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $this->job))->assertInertia(fn (Assert $p) => $p->where('job.invoice_total', 805));
    }

    public function test_a_deposit_is_held_and_comes_off_the_invoice(): void
    {
        $pay = fn (float $n, string $m = 'cash') => $this->post(route('workshop.deposits.store', $this->job), ['payments' => [['method' => $m, 'amount' => $n, 'tendered' => $n]]]);
        $books = fn (string $code) => round((float) GlJournalLine::whereHas('account', fn ($q) => $q->where('account_code', $code))->sum('credit') - (float) GlJournalLine::whereHas('account', fn ($q) => $q->where('account_code', $code))->sum('debit'), 2);
        $pay(100, 'account')->assertSessionHasErrors('deposit');
        $pay(300)->assertSessionHasNoErrors();
        $pay(50)->assertSessionHasNoErrors();
        $this->assertSame([350.0, -350.0], [$books(Books::ORDER_DEPOSITS), $books(Books::TILL)]);
        $this->assertSame(350.0, (float) collect(app(CashupService::class)->forDay(today()->toDateString())['by_method'])->firstWhere('method', 'cash')['total']);

        $this->move('cancelled')->assertSessionHasErrors('status');
        $this->post(route('workshop.deposits.give-back', JobCardDeposit::where('amount', 50)->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertSame(300.0, $books(Books::ORDER_DEPOSITS));
        $this->assertSame(300.0, (float) collect(app(CashupService::class)->forDay(today()->toDateString())['by_method'])->firstWhere('method', 'cash')['total']);

        $this->labour();
        $this->post(route('workshop.estimates.agreed', $this->job), ['name' => 'Lerato']);
        $this->move('in_progress');
        $this->move('completed');
        $this->post(route('workshop.jobs.invoice', $this->job), ['payments' => [['method' => 'cash', 'amount' => 160, 'tendered' => 200]]])->assertSessionHasNoErrors();
        $this->assertSame([460.0, 0.0, -460.0], [(float) SalesDocument::firstOrFail()->total_incl, $books(Books::ORDER_DEPOSITS), $books(Books::TILL)]);
        $this->assertSame('used', JobCardDeposit::where('amount', 300)->value('state'));
        $this->assertAllGreen();
    }

    public function test_with_the_switch_off_everything_is_as_before(): void
    {
        $this->setSetting('feature.workshop.estimates', false);
        $this->part();
        $this->assertSame([8.0, 0], [(float) $this->level()->qty_on_hand, JobCardEstimate::count()]);
        $this->move('in_progress')->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $this->job))->assertInertia(fn (Assert $p) => $p->where('estimates', null));
    }
}
