<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;

/**
 * Goods that go from one company of the owner to another: a sale by the one, a purchase by the other. The
 * ordinary papers and entries of a sale and a purchase are made, so books, VAT and stock need nothing special.
 * Called by StockMovementService inside its transaction.
 */
class SisterCompanies
{
    public function __construct(
        private readonly Companies $companies,
        private readonly SettingsService $settings,
        private readonly SalesPostingService $sales,
        private readonly GrnPostingService $grns,
        private readonly SupplierInvoiceService $invoices,
        private readonly NumberSequenceService $sequences,
    ) {}

    public function between(StockTransfer $transfer): bool
    {
        return $this->companies->many() && ! $this->companies->sameCompany((int) $transfer->from_branch_id, (int) $transfer->to_branch_id);
    }

    /** What the sister pays for one piece, without VAT. */
    public function price(int $partId, int $fromBranch): float
    {
        $cost = (float) StockLevel::where('part_id', $partId)->where('branch_id', $fromBranch)->value('average_cost');

        return max(0.01, round($cost * (1 + (float) $this->settings->get('companies.transfer_markup_pct', $fromBranch) / 100), 2));
    }

    public function sell(StockTransfer $transfer, ?int $userId): SalesDocument
    {
        $buyer = $this->companies->of((int) $transfer->to_branch_id);
        $lines = [];
        foreach ($transfer->lines as $line) {
            $line->update(['price' => $this->price($line->part_id, $transfer->from_branch_id)]);
            $lines[] = ['part_id' => $line->part_id, 'qty' => (float) $line->qty, 'unit_price' => (float) $line->price, 'discount_pct' => 0];
        }
        $pricing = app(PricingService::class);
        $sums = $pricing->settle(array_map(fn ($l) => $pricing->lineMaths($l), $lines));
        $total = round(array_sum(array_column($sums, 'line_total_excl')) + array_sum(array_column($sums, 'vat_amount')), 2);

        $invoice = $this->sales->postInvoice($this->customer($buyer), $transfer->from_branch_id, $lines, [['method' => 'account', 'amount' => $total]], $userId,
            attributes: ['notes' => "Stock move {$transfer->transfer_number}"]);
        foreach ($transfer->lines as $line) {
            $line->update(['unit_cost' => (float) $invoice->lines->firstWhere('part_id', $line->part_id)->unit_cost]);
        }
        $transfer->update(['sales_document_id' => $invoice->id]);

        return $invoice;
    }

    public function buy(StockTransfer $transfer, ?int $userId): PurchaseOrder
    {
        $invoice = $transfer->salesDocument;
        $order = PurchaseOrder::create([
            'po_number' => $this->sequences->next('purchase_order', $transfer->to_branch_id), 'supplier_id' => $this->supplier($this->companies->of((int) $transfer->from_branch_id))->id,
            'branch_id' => $transfer->to_branch_id, 'buyer_id' => $userId, 'status' => 'confirmed', 'order_date' => $invoice->document_date->toDateString(),
            'supplier_ref' => $invoice->document_number, 'notes' => "Stock move {$transfer->transfer_number}", 'subtotal' => $invoice->subtotal_excl, 'total' => $invoice->subtotal_excl,
        ]);
        $received = [];
        foreach ($transfer->lines as $line) {
            $ordered = $order->lines()->create(['part_id' => $line->part_id, 'description' => $line->part->description, 'qty_ordered' => $line->qty, 'unit_cost' => $line->price,
                'line_total' => round((float) $line->qty * (float) $line->price, 2), 'buy_factor' => 1]);
            $received[] = ['po_line_id' => $ordered->id, 'qty_received' => (float) $line->qty];
        }
        $grn = $this->grns->receive($order, $received, $invoice->document_number, $userId);
        $this->invoices->capture($grn, $invoice->document_number, $invoice->document_date->toDateString(), (float) $invoice->subtotal_excl, (float) $invoice->vat_amount, $userId);
        $transfer->update(['purchase_order_id' => $order->id]);

        return $order;
    }

    public function customer(Company $sister): Customer
    {
        return Customer::firstOrCreate(['sister_company_id' => $sister->id], $this->card($sister) + ['customer_number' => $this->sequences->next('customer'), 'type' => 'business', 'credit_limit' => 0]);
    }

    public function supplier(Company $sister): Supplier
    {
        return Supplier::firstOrCreate(['sister_company_id' => $sister->id], $this->card($sister) + ['supplier_number' => $this->sequences->next('supplier')]);
    }

    /** After a change of the company its cards follow. */
    public function rename(Company $sister): void
    {
        Customer::where('sister_company_id', $sister->id)->first()?->update($this->card($sister));
        Supplier::where('sister_company_id', $sister->id)->first()?->update($this->card($sister));
    }

    private function card(Company $sister): array
    {
        return ['name' => $sister->name, 'phone' => $sister->phone, 'email' => $sister->email, 'address' => $sister->address, 'vat_number' => $sister->vat_number, 'payment_terms_days' => 30];
    }

    /** Branches of other companies, so that the screen can say what a move to them is. @return array<int, string> branch => company */
    public function others(int $fromBranch): array
    {
        $own = $this->companies->idOf($fromBranch);
        $names = $this->companies->all()->pluck('name', 'id');

        return ! $this->companies->many() ? [] : Branch::where('status', 'active')->get(['id', 'company_id'])
            ->filter(fn (Branch $b) => $this->companies->idOf($b) !== $own)->mapWithKeys(fn (Branch $b) => [$b->id => $names[$this->companies->idOf($b)]])->all();
    }
}
