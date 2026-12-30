<?php

namespace Tests\Support;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\DeliveryNote;
use App\Models\GoodsReceivedNote;
use App\Models\Layby;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierReturn;
use App\Models\Technician;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Platform\Models\Business;
use App\Platform\Services\ProvisionBusiness;
use App\Services\ArReceiptService;
use App\Services\JobCardService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\StockLedgerService;
use Illuminate\Support\Facades\File;

/** Two complete shops with the same ids inside and their own word on everything. */
trait TwoShops
{
    protected string $shopsDir;

    protected Business $alpha;

    protected Business $beta;

    protected function makeShops(bool $filled = true): void
    {
        $this->shopsDir = sys_get_temp_dir().'/sparespro-tests-'.getmypid().'/shops';
        File::ensureDirectoryExists($this->shopsDir);
        $this->useTenancy($this->shopsDir);
        $this->alpha = $this->shop('Alpha');
        $this->beta = $this->shop('Beta');
        if ($filled) {
            foreach ([[$this->alpha, 'ALPHAWORD'], [$this->beta, 'BETAWORD']] as [$shop, $word]) {
                $shop->within(fn () => $this->fill($word));
            }
        }
    }

    protected function shop(string $name): Business
    {
        return app(ProvisionBusiness::class)->create([
            'name' => "{$name}WORD Spares", 'slug' => strtolower($name), 'owner_name' => "{$name} Owner",
            'owner_email' => strtolower($name).'@example.test',
        ])['business'];
    }

    protected function at(Business $shop, string $path = '/'): string
    {
        return 'http://'.$shop->primaryDomain().'/'.ltrim($path, '/');
    }

    /** Sign in as the shop's owner, the way a person does. */
    protected function signIn(Business $shop, string $password = 'Correct-horse-1'): void
    {
        $shop->within(fn () => User::where('email', $shop->contact_email)->firstOrFail()
            ->update(['password' => $password, 'password_changed_at' => now()]));
        $this->post($this->at($shop, 'login'), ['login' => $shop->contact_email, 'password' => $password])->assertRedirect();
    }

    private function fill(string $w): void
    {
        $user = User::firstOrFail();
        $branch = Branch::firstOrFail();
        $price = $w === 'ALPHAWORD' ? 45.00 : 77.00;
        $part = Part::factory()->create(['part_number' => "PN-{$w}", 'description' => "Brake pads {$w}"]);
        app(StockLedgerService::class)->post($part->id, $branch, 'OPENING_BALANCE', 50, 22.50, 'Test', 1);
        $list = PriceList::where('is_default', true)->firstOrFail();
        PriceListItem::create(['price_list_id' => $list->id, 'part_id' => $part->id, 'price' => $price]);

        $customer = Customer::create(['customer_number' => "C-{$w}", 'type' => 'business', 'name' => "Customer {$w}", 'price_list_id' => $list->id,
            'payment_terms_days' => 30, 'credit_limit' => 5000]);
        $line = app(PricingService::class)->computeLine(2, $price, 0);
        $invoice = app(SalesPostingService::class)->postInvoice($customer, $branch->id, [['part_id' => $part->id, 'qty' => 2, 'unit_price' => $price]],
            [['method' => 'account', 'amount' => $line['line_total_incl']]]);
        app(ArReceiptService::class)->postReceipt($customer, $branch->id, 'eft', 10, [['document_id' => $invoice->id, 'amount' => 10]], "EFT {$w}", null, $user->id);

        $supplier = Supplier::create(['supplier_number' => "S-{$w}", 'name' => "Supplier {$w}", 'payment_terms_days' => 30]);
        $order = PurchaseOrder::create(['po_number' => "PO-{$w}", 'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'buyer_id' => $user->id,
            'status' => 'received', 'order_date' => now()->toDateString(), 'subtotal' => 68, 'total' => 68]);
        $orderLine = $order->lines()->create(['part_id' => $part->id, 'description' => $w, 'qty_ordered' => 20, 'unit_cost' => 3.40, 'line_total' => 68, 'qty_received' => 20]);
        $grn = GoodsReceivedNote::create(['grn_number' => "GRN-{$w}", 'po_id' => $order->id, 'supplier_id' => $supplier->id, 'branch_id' => $branch->id,
            'received_by' => $user->id, 'received_date' => now()->toDateString(), 'status' => 'posted', 'posted_at' => now()]);
        $grn->lines()->create(['po_line_id' => $orderLine->id, 'part_id' => $part->id, 'qty_received' => 20, 'qty_rejected' => 0, 'unit_cost' => 3.40]);
        SupplierInvoice::create(['invoice_number' => "SI-{$w}", 'supplier_ref' => $w, 'supplier_id' => $supplier->id, 'grn_id' => $grn->id,
            'invoice_date' => now()->toDateString(), 'subtotal' => 68, 'vat_amount' => 10.20, 'total' => 78.20, 'status' => 'posted']);
        SupplierReturn::create(['return_number' => "SR-{$w}", 'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'reason' => 'damaged', 'status' => 'draft'])
            ->lines()->create(['part_id' => $part->id, 'qty' => 1, 'unit_cost' => 3.40]);

        Layby::create(['layby_number' => "LB-{$w}", 'customer_id' => $customer->id, 'branch_id' => $branch->id, 'total' => 500, 'deposit_paid' => 150, 'status' => 'active']);
        DeliveryNote::create(['delivery_number' => "DN-{$w}", 'customer_id' => $customer->id, 'branch_id' => $branch->id,
            'delivery_date' => now()->toDateString(), 'driver' => $w, 'status' => 'dispatched']);
        $car = CustomerVehicle::create(['customer_id' => $customer->id, 'registration' => $w, 'year' => 2018]);
        $mechanic = Technician::create(['name' => "Mechanic {$w}", 'skill_level' => 'qualified', 'cost_rate' => 8]);
        $jobs = app(JobCardService::class);
        $job = $jobs->create($branch->id, ['customer_id' => $customer->id, 'vehicle_id' => $car->id, 'reported_fault' => "Fault {$w}"], $user->id);
        $jobs->assignTechnician($job, $mechanic->id);
        WarrantyClaim::create(['claim_number' => "WC-{$w}", 'job_card_id' => $job->id, 'status' => 'draft', 'fault' => $w, 'claim_amount' => 120]);
    }
}
