<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\DeliveryNote;
use App\Models\GlJournal;
use App\Models\GoodsReceivedNote;
use App\Models\JobCard;
use App\Models\Layby;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\SerialNumber;
use App\Models\StockAdjustment;
use App\Models\StockTake;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\SystemRoute;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Services\ArReceiptService;
use App\Services\BranchContext;
use App\Services\JobCardService;
use App\Services\SalesPostingService;
use App\Services\SettingsService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** Branches are real: a person works at theirs and sees nothing of the others (docs/product/12 §12.2). */
class BranchContextTest extends TestCase
{
    use RefreshDatabase;

    private Branch $north;

    private Branch $south;

    private Part $part;

    private Customer $customer;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(DatabaseSeeder::class);
        $this->north = Branch::where('is_main_branch', true)->firstOrFail();
        $this->south = Branch::create([...$this->north->only('company_id', 'address', 'city', 'phone', 'email'), 'name' => 'South shop', 'code' => 'SOU-01', 'status' => 'active', 'is_main_branch' => false]);
        $this->part = Part::factory()->create(['part_number' => 'SHARED-1']);
        PriceListItem::create(['price_list_id' => PriceList::where('is_default', true)->value('id'), 'part_id' => $this->part->id, 'price' => 100]);
        $this->customer = Customer::create(['customer_number' => 'C-1', 'type' => 'business', 'name' => 'Shared Customer', 'payment_terms_days' => 30, 'credit_limit' => 100000]);
        $this->supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => 'Shared Supplier', 'payment_terms_days' => 30]);
        CustomerVehicle::create(['customer_id' => $this->customer->id, 'registration' => 'SHARED GP', 'year' => 2018]);
        foreach ([$this->north, $this->south] as $branch) {
            app(StockLedgerService::class)->post($this->part->id, $branch, 'OPENING_BALANCE', 50, 40, 'Test', 1);
        }
    }

    /** May open every screen, but only works at these branches. */
    private function person(Branch ...$at): User
    {
        $role = Role::firstOrCreate(['name' => 'Everything but all branches'], ['description' => 'x']);
        $role->systemRoutes()->sync(SystemRoute::where('name', '!=', 'branch.all')->pluck('id'));
        $user = User::factory()->create(['password_changed_at' => now()]);
        $user->roles()->attach($role);
        foreach ($at as $i => $branch) {
            $user->branches()->attach($branch->id, ['is_home' => $i === 0]);
        }

        return $user;
    }

    private function owner(): User
    {
        $user = User::factory()->create(['password_changed_at' => now()]);
        $user->roles()->attach(Role::where('name', 'Superuser')->value('id'));

        return $user;
    }

    /** One of every document, each carrying the branch's own word. */
    private function fill(Branch $branch, string $w): void
    {
        $user = User::firstOrFail();
        $base = ['branch_id' => $branch->id];
        $today = now()->toDateString();
        $invoice = app(SalesPostingService::class)->postInvoice($this->customer, $branch->id, [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => 100]], [['method' => 'account', 'amount' => 115]]);
        $invoice->forceFill(['document_number' => "INV-{$w}"])->save();
        $receipt = app(ArReceiptService::class)->postReceipt($this->customer, $branch->id, 'eft', 10, [['document_id' => $invoice->id, 'amount' => 10]], "EFT {$w}", null, $user->id);
        $receipt->forceFill(['receipt_number' => "RCP-{$w}"])->save();
        GlJournal::where('branch_id', $branch->id)->get()->each(fn ($j) => $j->forceFill(['journal_number' => "JNL-{$w}-{$j->id}", 'description' => "Entry {$w}"])->save());
        foreach (['quotation' => 'open', 'order' => 'confirmed', 'credit_note' => 'posted'] as $type => $status) {
            $doc = SalesDocument::create($base + ['document_type' => $type, 'document_number' => "{$type}-{$w}", 'customer_id' => $this->customer->id, 'document_date' => $today, 'status' => $status,
                'currency_code' => 'ZAR', 'exchange_rate' => 1, 'subtotal_excl' => 100, 'vat_amount' => 15, 'total_incl' => 115, 'credit_mode' => 'account', 'parent_document_id' => $type === 'credit_note' ? $invoice->id : null]);
            $doc->lines()->create(['part_id' => $this->part->id, 'description' => $w, 'qty' => 1, 'unit_price' => 100, 'vat_rate' => 15, 'line_total_excl' => 100, 'line_vat' => 15, 'line_total_incl' => 115]);
        }
        $order = PurchaseOrder::create($base + ['po_number' => "PO-{$w}", 'supplier_id' => $this->supplier->id, 'buyer_id' => $user->id, 'status' => 'submitted', 'order_date' => $today, 'subtotal' => 68, 'total' => 68]);
        $line = $order->lines()->create(['part_id' => $this->part->id, 'description' => $w, 'qty_ordered' => 20, 'unit_cost' => 3.4, 'line_total' => 68, 'qty_received' => 10]);
        foreach (['a', 'b'] as $n) {
            $grn = GoodsReceivedNote::create($base + ['grn_number' => "GRN-{$w}-{$n}", 'po_id' => $order->id, 'supplier_id' => $this->supplier->id, 'received_by' => $user->id, 'received_date' => $today, 'status' => 'posted', 'posted_at' => now()]);
            $grn->lines()->create(['po_line_id' => $line->id, 'part_id' => $this->part->id, 'qty_received' => 10, 'qty_rejected' => 0, 'unit_cost' => 3.4]);
        }
        SupplierInvoice::create(['invoice_number' => "SI-{$w}", 'supplier_ref' => $w, 'supplier_id' => $this->supplier->id, 'grn_id' => $grn->id, 'invoice_date' => $today, 'due_date' => $today, 'subtotal' => 68, 'vat_amount' => 10.2, 'total' => 78.2, 'status' => 'posted']);
        SupplierPayment::create($base + ['payment_number' => "PAY-{$w}", 'supplier_id' => $this->supplier->id, 'payment_date' => $today, 'method' => 'eft', 'amount' => 5, 'status' => 'posted']);
        SupplierReturn::create($base + ['return_number' => "SR-{$w}", 'supplier_id' => $this->supplier->id, 'reason' => 'damaged', 'status' => 'credited'])->lines()->create(['part_id' => $this->part->id, 'qty' => 1, 'unit_cost' => 3.4]);
        Layby::create($base + ['layby_number' => "LB-{$w}", 'customer_id' => $this->customer->id, 'total' => 500, 'deposit_paid' => 150, 'status' => 'active']);
        DeliveryNote::create($base + ['delivery_number' => "DN-{$w}", 'customer_id' => $this->customer->id, 'delivery_date' => $today, 'driver' => $w, 'status' => 'dispatched']);
        SerialNumber::create($base + ['part_id' => $this->part->id, 'serial' => "SN-{$w}", 'status' => 'in_stock']);
        StockAdjustment::create($base + ['adjustment_number' => "ADJ-{$w}", 'reason_code' => 'damaged', 'status' => 'posted', 'notes' => $w]);
        StockTake::create($base + ['take_number' => "ST-{$w}", 'type' => 'full', 'scope' => 'full', 'status' => 'counting', 'started_by' => $user->id]);
        $jobs = app(JobCardService::class);
        $job = $jobs->create($branch->id, ['customer_id' => $this->customer->id, 'vehicle_id' => CustomerVehicle::value('id'), 'reported_fault' => "Fault {$w}"], $user->id);
        $job->forceFill(['job_number' => "JC-{$w}"])->save();
        WarrantyClaim::create(['claim_number' => "WC-{$w}", 'job_card_id' => $job->id, 'status' => 'draft', 'fault' => $w, 'claim_amount' => 120]);
    }

    public function test_no_screen_shows_the_work_of_a_branch_where_a_person_does_not_work(): void
    {
        $this->withoutVite();
        $this->fill($this->north, 'NORTHWORD');
        $this->fill($this->south, 'SOUTHWORD');
        $this->actingAs($this->person($this->south));

        $values = ['entity' => 'customers', 'module' => 'sales', 'path' => 'README.md', 'key' => 'dashboard'];
        $leaks = $broken = [];
        $own = 0;
        foreach (Route::getRoutes()->getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! in_array('GET', $r->methods(), true) || $r->getDomain() || preg_match('/^(login|logout|welcome|debugbar|storage|password|ignition|platform)/', $name)) {
                continue;
            }
            // Ids 1 and 2: whatever the kind of document, one of each branch is tried.
            foreach (str_contains($r->uri(), '{') ? [1, 2, 3, 5, 8] : [1] as $id) {
                $response = $this->get('/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $values[$m[1]] ?? $id, $r->uri()), '/'));
                $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent()
                    : ($response->baseResponse instanceof BinaryFileResponse ? '' : (string) $response->getContent());
                if (($at = stripos($body, 'NORTHWORD')) !== false && $name !== 'customers.statement.csv') { // one debt, one statement
                    $leaks[$name] = "{$name} #{$id} …".substr($body, max(0, $at - 100), 160);
                }
                if ($response->getStatusCode() >= 500) {
                    $broken[$name] = $name.': '.$response->exception?->getMessage();
                }
                $own += stripos($body, 'SOUTHWORD') !== false ? 1 : 0;
            }
        }
        $this->assertSame([], array_values($leaks));
        $this->assertSame([], array_values($broken));
        $this->assertGreaterThan(40, $own, 'Too few screens showed the branch\'s own work, so this would not notice a leak.');
    }

    public function test_work_is_recorded_at_the_branch_on_the_screen(): void
    {
        $user = $this->person($this->south, $this->north);
        $sale = ['customer_id' => Customer::walkIn()->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115, 'tendered' => 115]]];

        $this->actingAs($user)->post(route('sales.pos.store'), $sale)->assertSessionHasNoErrors();
        $this->assertSame($this->south->id, SalesDocument::latest('id')->first()->branch_id);

        $this->post(route('branch.switch'), ['to' => $this->north->id])->assertRedirect();
        $this->post(route('sales.pos.store'), $sale)->assertSessionHasNoErrors();
        $this->assertSame($this->north->id, SalesDocument::latest('id')->first()->branch_id);
        $this->get(route('sales.pos'))->assertInertia(fn ($p) => $p->where('branch.id', $this->north->id)->where('branchBar.all', false)->has('branchBar.list', 2));
    }

    public function test_a_person_cannot_write_or_switch_to_another_branch(): void
    {
        $this->fill($this->north, 'NORTHWORD');
        $this->actingAs($this->person($this->south));

        $this->post(route('branch.switch'), ['to' => $this->north->id])->assertForbidden();
        $this->post(route('branch.all'))->assertForbidden();
        $this->get(route('sales.invoices.index', ['branch_id' => $this->north->id]))->assertForbidden();
        $this->post(route('inventory.bins.store'), ['branch_id' => $this->north->id, 'code' => 'X-1'])->assertForbidden();
        $this->post(route('workshop.jobs.transition', JobCard::where('branch_id', $this->north->id)->first()), ['status' => 'cancelled'])->assertForbidden();
        $this->assertDatabaseMissing('bin_locations', ['code' => 'X-1']);
    }

    public function test_the_owner_sees_all_branches_together_or_one(): void
    {
        $this->fill($this->north, 'NORTHWORD');
        $this->fill($this->south, 'SOUTHWORD');
        $this->actingAs($this->owner());

        $this->get(route('purchasing.orders.index'))->assertSee('NORTHWORD')->assertDontSee('SOUTHWORD');
        $this->post(route('branch.all'))->assertRedirect();
        $this->get(route('purchasing.orders.index'))->assertSee('NORTHWORD')->assertSee('SOUTHWORD');
        $this->post(route('branch.switch'), ['to' => $this->south->id]);
        $this->get(route('purchasing.orders.index'))->assertDontSee('NORTHWORD')->assertSee('SOUTHWORD');
        // Another branch's document still opens for somebody who may see all.
        $this->get(route('purchasing.orders.show', PurchaseOrder::where('po_number', 'PO-NORTHWORD')->first()))->assertOk();
    }

    public function test_a_debt_is_one_debt_wherever_it_was_made(): void
    {
        $this->fill($this->north, 'NORTHWORD');
        $before = $this->customer->fresh()->arBalance();
        $this->actingAs($this->person($this->south));
        $this->assertSame($before, $this->customer->fresh()->arBalance());
        $this->get(route('customers.statement.csv', $this->customer))->assertOk();
    }

    public function test_with_one_branch_nothing_about_branches_is_shown(): void
    {
        $this->south->update(['status' => 'inactive']);
        $this->actingAs($this->owner())->get(route('sales.pos'))->assertInertia(fn ($p) => $p->where('branchBar', null));
        $this->assertNull(app(BranchContext::class)->seen());
    }

    public function test_a_branch_without_a_workshop_has_no_workshop_menu(): void
    {
        $user = $this->person($this->south, $this->north);
        app(SettingsService::class)->set('feature.workshop', false, $this->south);
        $this->actingAs($user)->get(route('workshop.jobs.index'))->assertForbidden();
        $this->post(route('branch.switch'), ['to' => $this->north->id]);
        $this->get(route('workshop.jobs.index'))->assertOk();
    }
}
