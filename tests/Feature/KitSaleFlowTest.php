<?php

namespace Tests\Feature;

use App\Models\CustomerVehicle;
use App\Models\Kit;
use App\Models\PartCategory;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\VehicleMake;
use App\Services\JobCardService;
use App\Services\ReportService;
use App\Services\SalesPostingService;
use App\Services\SalesQuoteService;
use App\Services\WorkshopInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** A kit at the till, on a quote and on a job: its parts leave the shelf, its price is posted to the cent. */
class KitSaleFlowTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private function onHand(int $part): float
    {
        return (float) StockLevel::where('part_id', $part)->where('branch_id', $this->north->id)->value('qty_on_hand');
    }

    private function sell(array $kit, float $pay, array $lines = [])
    {
        return $this->actingAs($this->owner)->post(route('sales.pos.store'), ['customer_id' => $this->customer->id, 'lines' => $lines, 'kits' => [$kit], 'payments' => [['method' => 'cash', 'amount' => $pay]]]);
    }

    public function test_a_kit_and_a_part_on_one_sale(): void
    {
        $this->stockIntoBooks();
        $this->kit->update(['pricing' => 'one_price', 'price_good' => 499.99]);
        $this->sell(['kit_id' => $this->kit->id, 'qty' => 2], 999.98 + 115, [['part_id' => $this->part->id, 'qty' => 1]])->assertSessionHasNoErrors();

        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $this->assertSame(1114.98, (float) $invoice->total_incl);
        $this->assertCount(2, $invoice->lines->where('kit_id', $this->kit->id));
        $this->assertSame('Service', $invoice->lines->firstWhere('kit_id', $this->kit->id)->kit_name);
        $report = app(ReportService::class)->kits(today()->toDateString(), today()->toDateString());
        $sales = round($invoice->lines->whereNotNull('kit_ref')->sum('line_total_excl'), 2);
        $this->assertSame([['kit_id' => $this->kit->id, 'name' => 'Service', 'times' => 1, 'sales' => $sales, 'profit' => round($sales - 2 * (40 + 5 * 50), 2)]], $report['kits']);
        $this->assertSame([], $report['swapped']);
        $this->assertSame([4.0, 13.0], [$this->onHand($this->filter->id), $this->onHand($this->oil->id)]);
        $this->assertBooksAgree();
    }

    public function test_the_same_kit_twice_and_the_kit_changed_later_leaves_the_sale_alone(): void
    {
        $this->actingAs($this->owner)->post(route('sales.pos.store'), ['customer_id' => $this->customer->id,
            'kits' => [['kit_id' => $this->kit->id, 'qty' => 1], ['kit_id' => $this->kit->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1150]]])->assertSessionHasNoErrors();
        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $this->assertCount(2, $invoice->lines->pluck('kit_ref')->unique());

        $this->patch(route('sales.kits.update', $this->kit), ['name' => 'Renamed', 'kind' => 'service', 'pricing' => 'add_up', 'lines' => [['type' => 'part', 'part_id' => $this->part->id, 'qty' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame('Service', $invoice->fresh()->lines[0]->kit_name);
        $this->assertSame(1, $this->kit->fresh()->lines()->count());
    }

    public function test_not_enough_stock_and_switched_off_are_refused(): void
    {
        $this->sell(['kit_id' => $this->kit->id, 'qty' => 5], 2875)->assertSessionHasErrors();
        $this->assertSame(0, SalesDocument::count());
        $this->assertSame(6.0, $this->onHand($this->filter->id));

        $this->turn('sales.kits', false);
        $this->sell(['kit_id' => $this->kit->id, 'qty' => 1], 575)->assertSessionHasErrors();
    }

    public function test_one_part_of_a_kit_comes_back(): void
    {
        $this->stockIntoBooks();
        $this->sell(['kit_id' => $this->kit->id, 'qty' => 1], 575);
        $invoice = SalesDocument::where('document_type', 'invoice')->firstOrFail();
        $line = $invoice->lines->firstWhere('part_id', $this->filter->id);
        $credit = app(SalesPostingService::class)->postCreditNote($invoice, [['line_id' => $line->id, 'qty' => 1, 'restock' => true]], 'refund_cash', 'Wrong filter', $this->owner->id);
        $this->assertSame(115.0, (float) $credit->total_incl);
        $this->assertSame(6.0, $this->onHand($this->filter->id));
        $this->assertBooksAgree();
    }

    public function test_quote_to_invoice_keeps_the_kit_price(): void
    {
        $this->kit->update(['pricing' => 'one_price', 'price_good' => 499.99]);
        $this->actingAs($this->owner)->post(route('sales.quotes.store'), ['customer_id' => $this->customer->id, 'kits' => [['kit_id' => $this->kit->id, 'qty' => 3]]])->assertSessionHasNoErrors();
        $quote = SalesDocument::where('document_type', 'quotation')->firstOrFail();
        $this->assertSame(1499.97, (float) $quote->total_incl);
        $this->get(route('sales.quotes.show', $quote))->assertOk();
        $this->get(route('sales.quotes.print', $quote))->assertOk();

        $order = app(SalesQuoteService::class)->convertToOrder($quote, false, $this->owner->id);
        $invoice = app(SalesPostingService::class)->invoiceOrder($order, [['method' => 'card', 'amount' => 1499.97]], $this->owner->id);
        $this->assertSame(1499.97, (float) $invoice->total_incl);
        $this->assertSame($this->kit->id, $invoice->lines[0]->kit_id);
        foreach (['show', 'print', 'receipt'] as $page) {
            $this->get(route("sales.invoices.{$page}", $invoice))->assertOk();
        }
    }

    public function test_a_kit_on_a_job_takes_the_parts_adds_the_labour_and_sets_the_next_service(): void
    {
        $this->kit->update(['pricing' => 'one_price', 'price_good' => 499.99]);
        $this->kit->lines()->create(['sort_order' => 5, 'type' => 'labour', 'description' => 'Service labour', 'qty' => 1.5]);
        $car = CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'KIT 123', 'make_id' => VehicleMake::value('id'), 'year' => 2015]);
        $jobs = app(JobCardService::class);
        $job = $jobs->create($this->north->id, ['customer_id' => $this->customer->id, 'vehicle_id' => $car->id, 'reported_fault' => 'Service', 'odometer_in' => 84000], $this->owner->id);

        $this->actingAs($this->owner)->post(route('workshop.jobs.kits.store', $job), ['kit_id' => $this->kit->id, 'qty' => 1])->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $job))->assertOk();
        $this->assertSame(5.0, $this->onHand($this->filter->id));
        $this->assertSame(1, $job->labours()->where('kit_id', $this->kit->id)->count());

        $job->labours()->update(['line_total' => 0, 'rate' => 0]);
        $job->update(['status' => 'completed']);
        $invoice = app(WorkshopInvoiceService::class)->invoiceJob($job->fresh(), [], $this->owner->id);
        $this->assertSame(499.99, round((float) $invoice->lines->where('line_type', 'part')->sum('line_total_incl'), 2));
        $car->refresh();
        $this->assertSame(94000, $car->next_service_km);
        $this->assertSame(now()->addMonths(12)->toDateString(), $car->next_service_date->toDateString());
    }

    public function test_the_kit_screens(): void
    {
        $this->actingAs($this->owner);
        foreach (['index', 'create'] as $page) {
            $this->get(route("sales.kits.{$page}"))->assertOk();
        }
        $this->get(route('sales.kits.edit', $this->kit))->assertOk();
        $this->getJson(route('sales.kits.lookup', ['q' => 'service']))->assertJsonPath('kits.0.from', 575);
        $this->getJson(route('sales.pos.part-lookup', ['q' => 'service']))->assertJsonPath('kits.0.id', $this->kit->id);
        $this->postJson(route('sales.kits.work-out', $this->kit), ['qty' => 2])->assertJsonPath('kit.incl', 1150);
        $oils = PartCategory::firstOrCreate(['code' => 'OIL-ENG'], ['name' => 'Engine Oils']); // no oil in the shop yet: the type is still filled in
        $this->postJson(route('sales.kits.suggest'), ['template' => 'minor_service', 'make_id' => VehicleMake::value('id')])->assertOk()->assertJsonCount(4, 'lines')->assertJsonPath('lines.2.category_id', $oils->id);
        $this->post(route('sales.kits.store'), ['name' => 'Empty', 'kind' => 'service', 'pricing' => 'add_up', 'lines' => [['type' => 'note', 'description' => 'x']]])->assertSessionHasErrors('lines');
        $this->post(route('sales.kits.copy', $this->kit))->assertSessionHasNoErrors();
        $this->assertSame(2, Kit::latest('id')->first()->lines()->count());
        $this->post(route('sales.kits.toggle', $this->kit));
        $this->assertFalse($this->kit->fresh()->is_active);
        $this->assertSame(0.0, app(ReportService::class)->netSales(now()->toDateString(), now()->toDateString()));
    }
}
