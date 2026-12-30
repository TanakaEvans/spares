<?php

namespace App\Services;

use App\Models\JobCardPart;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequisition;
use App\Models\SalesDocumentLine;
use App\Models\User;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Everything somebody asked for, in one list: what staff wrote down, and the parts that jobs and customer orders
 * wait for. A missing part of a job or an order is there by itself and is never typed again (product/18 §18.2).
 */
class RequisitionList
{
    private const COMING = ['draft', 'submitted', 'confirmed', 'partial'];

    public function __construct(private readonly ReorderService $reorder, private readonly BranchContext $branches) {}

    public function columns(bool $ordered = false): array
    {
        $columns = [ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('qty', 'How many', 'number'), ListPage::col('for', 'For', link: '*'), ListPage::col('who', 'Car, customer or who asked'), ListPage::col('needed', 'Needed by', 'date'), ListPage::col('supplier', 'Usual supplier', link: 'supplier'), ListPage::col('branch', 'Branch')];

        return $ordered ? [...$columns, ListPage::col('po_number', 'Order', link: 'purchase_order'), ListPage::col('expected', 'Expected', 'date'), ListPage::col('status', 'Order is', 'status')] : $columns;
    }

    /** Asked for, and not ordered. */
    public function toOrder(User $user): Collection
    {
        $all = PurchaseRequisition::seesAll($user);
        $part = fn (array $r, string $id) => ['id' => $id, 'part_number' => $r['part_number'], 'part_number_id' => $r['part_id'], 'description' => $r['description'], 'qty' => $r['suggested_qty'], 'supplier' => $r['preferred_supplier'], 'supplier_id' => $r['preferred_supplier_id'], 'branch' => $r['branch']];
        $staff = $this->reorder->forRequests($this->branches->seen())->when(! $all, fn ($rows) => $rows->where('by_id', $user->id))
            ->map(fn ($r) => $part($r, "r{$r['requisition_line_id']}") + ['for' => $r['requisition'], 'for_id' => $r['requisition_id'], 'for_type' => 'requisition', 'who' => $r['by'].($r['urgent'] ? ' · urgent' : ''), 'needed' => $r['needed_by']]);
        if (! $all) {
            return $staff->values();
        }
        $jobs = $this->reorder->forJobs($this->branches->seen())->map(fn ($r) => $part($r, "j{$r['job_part_id']}") + ['for' => $r['job_number'], 'for_id' => $r['job_id'], 'for_type' => 'job', 'who' => $r['car'], 'needed' => $r['promised_at']]);
        $customers = $this->reorder->forCustomers($this->branches->seen())->map(fn ($r) => $part($r, "c{$r['customer_line_id']}") + ['for' => $r['order_number'], 'for_id' => $r['order_id'], 'for_type' => 'order', 'who' => $r['customer'], 'needed' => null]);

        return collect([...$staff, ...$jobs, ...$customers])->sortBy(fn ($r) => $r['needed'] ?? '9999')->values();
    }

    /** On an order to a supplier, and not here yet. */
    public function onOrder(User $user): Collection
    {
        $all = PurchaseRequisition::seesAll($user);
        $lines = PurchaseOrderLine::whereColumn('qty_received', '<', 'qty_ordered')
            ->where(fn (Builder $q) => $all ? $q->whereNotNull('job_part_id')->orWhereNotNull('customer_line_id')->orWhereNotNull('requisition_line_id') : $q->whereHas('requisitionLine.requisition', fn ($x) => $x->where('requested_by', $user->id)))
            ->whereHas('purchaseOrder', fn ($q) => $q->seen()->whereIn('status', self::COMING))->with('purchaseOrder.supplier:id,name', 'purchaseOrder.branch:id,name', 'part:id,part_number,description', 'requisitionLine.requisition.requestedBy:id,name')->latest('id')->limit(500)->get();
        $jobs = JobCardPart::whereIn('id', $lines->pluck('job_part_id')->filter())->with('jobCard:id,job_number,vehicle_id,promised_at,drop_off_at,status', 'jobCard.vehicle:id,registration')->get()->keyBy('id');
        $orders = SalesDocumentLine::whereIn('id', $lines->pluck('customer_line_id')->filter())->with('document.customer:id,name')->get()->keyBy('id');

        return $lines->map(function (PurchaseOrderLine $l) use ($jobs, $orders) {
            $job = $jobs->get($l->job_part_id)?->jobCard;
            $order = $orders->get($l->customer_line_id)?->document;
            $asked = $l->requisitionLine?->requisition;
            $for = match (true) {
                $job !== null => ['for' => $job->job_number, 'for_id' => $job->id, 'for_type' => 'job', 'who' => $job->vehicle?->registration, 'needed' => $job->neededBy()?->toDateString()],
                $asked !== null => ['for' => $asked->number, 'for_id' => $asked->id, 'for_type' => 'requisition', 'who' => $asked->requestedBy?->name, 'needed' => $asked->needed_by?->toDateString()],
                default => ['for' => $order?->document_number, 'for_id' => $order?->id, 'for_type' => 'order', 'who' => $order?->customer?->name, 'needed' => null],
            };

            return $for + ['id' => $l->id, 'part_number' => $l->part?->part_number, 'part_number_id' => $l->part_id, 'description' => $l->part?->description ?? $l->description, 'qty' => round(((float) $l->qty_ordered - (float) $l->qty_received) * (float) $l->buy_factor, 2),
                'supplier' => $l->purchaseOrder->supplier?->name, 'supplier_id' => $l->purchaseOrder->supplier_id, 'branch' => $l->purchaseOrder->branch?->name, 'po_number' => $l->purchaseOrder->po_number, 'po_number_id' => $l->po_id,
                'expected' => $l->purchaseOrder->expected_date?->toDateString(), 'status' => $l->purchaseOrder->status];
        });
    }
}
