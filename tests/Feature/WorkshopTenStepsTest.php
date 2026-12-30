<?php

namespace Tests\Feature;

use App\Models\CustomerVehicle;
use App\Models\Expense;
use App\Models\JobCard;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\Technician;
use App\Models\VehicleAdvisedWork;
use App\Services\GrnPostingService;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** One car, from the phone call to the question how it was, with every way of working switched on (docs/product/06-workshop-pro.md §6.1). */
class WorkshopTenStepsTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    public function test_one_car_through_all_ten_steps(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        (new NumberSequenceSeeder)->run();
        foreach (['storeroom_issues', 'estimates', 'clocking', 'checklists'] as $way) {
            $this->turn("workshop.{$way}", true);
        }
        $this->setSetting('workshop.checkin_checklist', 'Radio');
        $this->setSetting('workshop.final_checklist', 'Road test done');
        $pads = $this->stocked('PADS-1', 250, 100, 0); // not in stock
        $this->stockIntoBooks();
        $sipho = Technician::create(['name' => 'Sipho', 'branch_id' => $this->north->id, 'is_active' => true, 'user_id' => $this->owner->id, 'cost_rate' => 100]);
        $car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'TEN 10 L']);
        $this->actingAs($this->owner);

        // 1 Booking, 2 check-in
        $this->post(route('workshop.bookings.store'), ['vehicle_id' => $car->id, 'drop_off_at' => today()->format('Y-m-d').'T10:00', 'estimated_hours' => 2, 'reported_fault' => 'Brakes squeak'])->assertSessionHasNoErrors();
        $job = JobCard::firstOrFail();
        $this->post(route('workshop.bookings.here', $job))->assertSessionHasNoErrors();
        $this->post(route('workshop.checks.in', $job), ['answers' => [['item' => 'Radio', 'answer' => 'yes']], 'fuel' => 2])->assertSessionHasNoErrors();

        // 3 Estimate, 4 the customer says yes, 5 a mechanic
        $this->post(route('workshop.jobs.labour.store', $job), ['description' => 'Fit pads', 'hours' => 2, 'rate' => 400])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.parts.store', $job), ['part_id' => $pads->id, 'qty' => 1, 'unit_price' => 250])->assertSessionHasNoErrors();
        $first = $job->estimates()->firstOrFail();
        $this->assertSame(0, $job->labours()->count());
        $this->post(route('workshop.estimates.send', $first), ['via' => 'whatsapp']);
        $this->post(route('workshop.estimates.answer', $first), ['yes' => $this->offered($job), 'name' => 'Lerato', 'via' => 'phone'])->assertSessionHasNoErrors();
        $job->refresh()->update(['technician_id' => $sipho->id]);
        $this->assertSame([1, 1], [$job->labours()->count(), $job->parts()->count()]);

        // 7 The part is not here: order it, receive it, hand it over
        $part = $job->parts()->firstOrFail();
        $this->post(route('workshop.jobs.parts.order', $part))->assertSessionHasNoErrors();
        $midas = Supplier::create(['supplier_number' => 'S1', 'name' => 'Midas', 'type' => 'local', 'payment_terms_days' => 30, 'lead_time_days' => 1, 'is_active' => true]);
        $this->post(route('inventory.reorder.create-pos'), ['branch_id' => $this->north->id, 'rows' => [['part_id' => $pads->id, 'qty' => 1, 'supplier_id' => $midas->id, 'cost' => 100, 'job_part_id' => $part->id]]])->assertSessionHasNoErrors();
        $order = PurchaseOrder::with('lines')->firstOrFail();
        app(GrnPostingService::class)->receive($order, [['po_line_id' => $order->lines[0]->id, 'qty_received' => 1]], 'DN1', $this->owner->id);
        $this->post(route('workshop.parts.hand-over', $part))->assertSessionHasNoErrors();
        $this->assertSame('issued', $part->fresh()->status);

        // 6 The mechanic works, 8 and finds more: one thing by another business wanted, one thing for later
        $this->post(route('workshop.my-jobs.start', $job))->assertSessionHasNoErrors();
        $this->travel(90)->minutes();
        $this->post(route('workshop.outside.store', $job), ['description' => 'Skim discs', 'outside_by' => 'Engineers', 'cost' => 200, 'price' => 300, 'ask' => true])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.labour.store', $job), ['description' => 'New shocks', 'hours' => 1, 'rate' => 900, 'ask' => true]);
        $extra = $job->estimates()->latest('id')->firstOrFail();
        $this->assertNotSame($first->id, $extra->id);
        $this->post(route('workshop.estimates.send', $extra), ['via' => 'print']);
        $this->post(route('workshop.estimates.answer', $extra), ['yes' => [$this->offered($job)[0]], 'name' => 'Lerato', 'via' => 'phone', 'advise' => ['description' => 'New shocks', 'priority' => 'next_service']])->assertSessionHasNoErrors();
        $this->assertSame(['New shocks'], VehicleAdvisedWork::pluck('description')->all());
        $this->post(route('workshop.outside.bill', $job->labours()->whereNotNull('outside_by')->firstOrFail()), ['total' => 230, 'with_vat' => true, 'paid_from' => 'later'])->assertSessionHasNoErrors();

        // 9 Checked, invoiced, handed over
        $this->post(route('workshop.my-jobs.finish', $job), ['work_done' => 'Pads and discs'])->assertSessionHasNoErrors();
        $this->assertSame('quality_check', $job->fresh()->status);
        $this->post(route('workshop.checks.final', $job), ['answers' => [['item' => 'Road test done', 'answer' => 'ok']]])->assertSessionHasNoErrors();
        $this->post(route('workshop.jobs.invoice', $job), ['payments' => [['method' => 'card', 'amount' => 1552.5]]])->assertSessionHasNoErrors();
        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $this->assertSame('1552.50', $invoice->total_incl); // (800 + 250 + 300) and 15% VAT: the shocks are not on it
        $this->assertSame([350.0, 100.0], [$job->fresh()->labourCost(), $job->fresh()->partsCost()]); // 1.5 hours at 100, and their 200
        $this->post(route('workshop.checks.collected', $job), ['collected_by' => 'Lerato'])->assertSessionHasNoErrors();
        $this->assertSame(1, Expense::where('status', 'unpaid')->count());
        $this->assertBooksAgree();

        // 10 How was it?
        $this->travel(4)->days();
        $this->get(route('workshop.follow-ups.index', ['show' => 'how']))->assertInertia(fn (Assert $p) => $p->where('due.0.vehicle_id', $car->id));
        $this->post(route('workshop.follow-ups.contact', $car), ['kind' => 'how', 'answer' => 'happy', 'channel' => 'phone', 'job_id' => $job->id])->assertSessionHasNoErrors();
        $this->get(route('workshop.vehicles.show', $car))->assertOk();
    }

    /** What the customer can say yes to on the newest estimate, as the screen shows it. */
    private function offered(JobCard $job): array
    {
        $list = $this->get(route('workshop.jobs.show', $job))->viewData('page')['props']['estimates']['list'];

        return array_column(collect($list)->sortByDesc('id')->first()['groups'], 'key');
    }
}
