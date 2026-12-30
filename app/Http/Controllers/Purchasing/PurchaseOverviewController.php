<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceivedNote;
use App\Models\GrnLine;
use App\Models\PurchaseOrder;
use App\Models\SupplierInvoice;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\ReorderService;
use App\Services\RequisitionList;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Buying in one view, and what was bought before. */
class PurchaseOverviewController extends Controller
{
    private const COMING = ['submitted', 'confirmed', 'partial'];

    public function dashboard(Request $request, ReorderService $reorder, BranchContext $branches, FeatureService $features, RequisitionList $list): Response
    {
        $may = fn (string $r) => $request->user()->hasRouteAccess($r) && $features->routeOpen($r, $branches->forFeatures());
        $tile = fn (string $label, $value, string $route, ?string $tone = null, array $params = []) => $may($route) ? compact('label', 'value', 'route', 'params') + ['tone' => $value > 0 ? $tone : null] : null;
        $orders = fn () => PurchaseOrder::seen()->whereIn('status', self::COMING);
        $asked = $list->toOrder($request->user());

        return Inertia::render('Overview', [
            'menu' => 'purchasing',
            'tiles' => array_values(array_filter([
                $tile('Asked for, not ordered', $asked->count(), 'purchasing.requisitions.index', 'amber'),
                $tile('Running low', $may('inventory.reorder.index') ? $reorder->belowReorder($branches->seen())->count() : 0, 'inventory.reorder.index', 'amber'),
                $tile('Orders saved, not sent', PurchaseOrder::seen()->where('status', 'draft')->count(), 'purchasing.orders.index', 'amber', ['status' => 'draft']),
                $tile('Orders on their way', $orders()->count(), 'purchasing.orders.index'),
                $tile('Late', $orders()->beforeDay('expected_date', today())->count(), 'purchasing.orders.index', 'red'),
                $tile('Deliveries without a bill', GoodsReceivedNote::seen()->where('status', 'posted')->whereNotIn('id', SupplierInvoice::whereIn('status', ['matched', 'posted'])->select('grn_id'))->count(), 'purchasing.invoices.index', 'amber'),
            ])),
            'lists' => [
                ['title' => 'Asked for', 'empty' => 'Nobody waits for a part.', 'more' => ['label' => 'All requisitions', 'route' => 'purchasing.requisitions.index'], 'columns' => $list->columns(), 'rows' => $asked->take(8)->values()],
                ['title' => 'Orders on their way', 'empty' => 'No order is open.', 'more' => ['label' => 'All orders', 'route' => 'purchasing.orders.index'],
                    'columns' => [ListPage::col('po_number', 'Order', link: 'purchase_order'), ListPage::col('supplier', 'Supplier', link: 'supplier'), ListPage::col('expected', 'Expected', 'date'), ListPage::col('total', 'Total', 'money'), ListPage::col('status', 'Status', 'status')],
                    'rows' => $orders()->with('supplier:id,name')->orderByRaw('expected_date IS NULL')->orderBy('expected_date')->limit(8)->get()->map(fn (PurchaseOrder $p) => ['id' => $p->id, 'po_number' => $p->po_number, 'po_number_id' => $p->id, 'supplier' => $p->supplier?->name, 'supplier_id' => $p->supplier_id, 'expected' => $p->expected_date?->toDateString(), 'total' => (float) $p->total, 'status' => $p->status])],
            ],
        ]);
    }

    public function history(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'purchasing', [
            ListPage::col('date', 'Came in', 'date'), ListPage::col('grn_number', 'Delivery', link: 'grn'), ListPage::col('supplier', 'Supplier', link: 'supplier'), ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'),
            ListPage::col('qty', 'How many', 'number'), ListPage::col('unit_cost', 'Cost each', 'money', sort: 'unit_cost'), ListPage::col('total', 'Total', 'money'), ListPage::col('po_number', 'Order', link: 'purchase_order'),
        ], $this->received(), [
            'map' => fn (GrnLine $l) => ['id' => $l->id, 'date' => $l->grn->received_date?->toDateString(), 'grn_number' => $l->grn->grn_number, 'grn_number_id' => $l->grn_id, 'supplier' => $l->grn->supplier?->name, 'supplier_id' => $l->grn->supplier_id,
                'part_number' => $l->part?->part_number, 'part_number_id' => $l->part_id, 'description' => $l->part?->description, 'qty' => (float) $l->qty_received - (float) $l->qty_rejected, 'unit_cost' => (float) $l->unit_cost,
                'total' => round(((float) $l->qty_received - (float) $l->qty_rejected) * (float) $l->unit_cost, 2), 'po_number' => $l->grn->purchaseOrder?->po_number, 'po_number_id' => $l->grn->po_id],
            'searchable' => ['part.part_number', 'grn.grn_number'], 'search' => 'Part, or delivery number…', 'date' => 'created_at', 'empty' => 'Nothing was received yet.',
        ]);
    }

    private function received()
    {
        return GrnLine::whereHas('grn', fn ($q) => $q->seen()->where('status', 'posted'))->with('grn.supplier:id,name', 'grn.purchaseOrder:id,po_number', 'part:id,part_number,description');
    }
}
