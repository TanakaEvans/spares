<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\ApprovalNeededException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\ApprovedSupplier;
use App\Models\Branch;
use App\Models\GlJournal;
use App\Models\Part;
use App\Models\StockAdjustment;
use App\Models\StockLedgerEntry;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ApprovalService;
use App\Services\BranchContext;
use App\Services\BusinessRules;
use App\Services\Companies;
use App\Services\FeatureService;
use App\Services\PlaceOrder;
use App\Services\ReorderService;
use App\Services\SisterCompanies;
use App\Services\StockMovementService;
use App\Support\ListExport;
use App\Support\ListRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use InvalidArgumentException;

/**
 * Adjustments, transfers and the reorder report (Modules 1.2/1.5).
 */
class StockMovementController extends Controller
{
    use ListQuery;

    // ── Adjustments ──────────────────────────────────────────────────────

    private function adjustmentsQuery(Request $request): Builder
    {
        return $this->listApply(
            StockAdjustment::seen()->with('branch:id,name', 'lines.part:id,part_number')
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
                ->when($request->string('reason')->toString(), fn ($q, $s) => $q->where('reason_code', $s))
                ->when($request->integer('branch_id'), fn ($q, $id) => $q->where('branch_id', $id)),
            $request,
            [
                'searchable' => ['adjustment_number', 'reason_code', 'notes'],
                'sortable' => [
                    'adjustment_number' => 'adjustment_number', 'created_at' => 'created_at',
                    'reason_code' => 'reason_code', 'status' => 'status', 'posted_at' => 'posted_at',
                ],
                'dateColumn' => 'created_at',
                'defaultSort' => ['id' => 'desc'],
            ]
        );
    }

    /** The filtered adjustment list as CSV or branded PDF (same filters as the grid). */
    public function exportAdjustments(Request $request): HttpResponse
    {
        $rows = new ListRows($this->adjustmentsQuery($request), fn (StockAdjustment $a) => [
            $a->adjustment_number, $a->branch?->name,
            ucwords(str_replace('_', ' ', $a->reason_code)),
            ucfirst($a->status),
            $a->created_at?->toDateString(), $a->posted_at?->toDateTimeString() ?? '—',
            $a->lines->count(),
        ]);

        return ListExport::respond($request, 'stock-adjustments', 'Correct a quantity',
            ['Correction No', 'Branch', 'Reason', 'Status', 'Created', 'Posted', 'Lines'], $rows);
    }

    public function adjustments(Request $request): Response
    {
        return Inertia::render('Inventory/Adjustments/Index', [
            'adjustments' => $this->adjustmentsQuery($request)
                ->pages(25)
                ->through(fn (StockAdjustment $a) => [
                    'id' => $a->id,
                    'adjustment_number' => $a->adjustment_number,
                    'branch_id' => $a->branch_id,
                    'branch' => $a->branch?->name,
                    'reason_code' => $a->reason_code,
                    'status' => $a->status,
                    'posted_at' => $a->posted_at?->toDateTimeString(),
                    'lines' => $a->lines->map(fn ($l) => [
                        'part_id' => $l->part_id,
                        'part_number' => $l->part?->part_number,
                        'direction' => $l->direction,
                        'qty' => (float) $l->qty,
                    ])->values(),
                ]),
            'branches' => app(BranchContext::class)->choices(),
            'filters' => $this->listFilters($request, ['status', 'reason', 'branch_id']),
        ]);
    }

    /** Read-only detail of a posted adjustment: lines, the write-off journal and who posted it. */
    public function showAdjustment(StockAdjustment $adjustment): Response
    {
        $adjustment->load([
            'branch:id,name', 'createdBy:id,name', 'journal:id,journal_number,journal_date,status',
            'stockTake:id,take_number,adjustment_id', 'lines.part:id,part_number,description',
        ]);

        $lines = $adjustment->lines->map(fn ($l) => [
            'id' => $l->id,
            'part_id' => $l->part_id,
            'part_number' => $l->part?->part_number,
            'description' => $l->part?->description,
            'direction' => $l->direction,
            'qty' => (float) $l->qty,
            'unit_cost' => (float) $l->unit_cost,
            'line_value' => round((float) $l->qty * (float) $l->unit_cost, 2) * ($l->direction === 'out' ? -1 : 1),
        ])->values();

        return Inertia::render('Inventory/Adjustments/Show', [
            'adjustment' => [
                'id' => $adjustment->id,
                'adjustment_number' => $adjustment->adjustment_number,
                'reason_code' => $adjustment->reason_code,
                'status' => $adjustment->status,
                'notes' => $adjustment->notes,
                'posted_at' => $adjustment->posted_at?->toDateTimeString(),
                'created_at' => $adjustment->created_at?->toDateTimeString(),
                'branch_id' => $adjustment->branch_id,
                'branch' => $adjustment->branch?->name,
                'created_by_id' => $adjustment->created_by,
                'created_by' => $adjustment->createdBy?->name,
                'journal_id' => $adjustment->gl_journal_id,
                'journal_number' => $adjustment->journal?->journal_number,
                'stock_take_id' => $adjustment->stockTake?->id,
                'stock_take_number' => $adjustment->stockTake?->take_number,
                'lines' => $lines,
                'net_value' => round((float) $lines->sum('line_value'), 2),
            ],
        ]);
    }

    public function storeAdjustment(Request $request, StockMovementService $service): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'reason_code' => ['required', 'in:opening,damage,write_off,correction,found,theft,expiry'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.direction' => ['required', 'in:in,out'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'gte:0', 'required_if:lines.*.direction,in'],
        ]);
        if ($data['reason_code'] === 'opening') {
            foreach ($data['lines'] as $line) {
                if ($line['direction'] !== 'in' || (float) $line['unit_cost'] <= 0) {
                    return back()->withErrors(['lines' => 'Stock you already had can only be put in, and every part needs its cost.']);
                }
            }
        }

        $rules = app(BusinessRules::class);
        $user = $request->user();
        try {
            $adjustment = DB::transaction(function () use ($service, $data, $rules, $user) {
                $adjustment = $service->postAdjustment((int) $data['branch_id'], $data['reason_code'], $data['lines'], $data['notes'] ?? null, $user->id);
                $value = round((float) $adjustment->lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_cost), 2);
                if ($rules->over('stock_correction', $value, (int) $data['branch_id']) && ! $rules->passes($user, 'stock_correction', $value, (int) $data['branch_id'])) {
                    throw new ApprovalNeededException('stock_correction', $value, 'This correction waits for approval.');
                }

                return $adjustment;
            });
        } catch (InsufficientStockException $e) {
            return back()->withErrors(['lines' => Part::find($e->context()['part_id'])?->part_number.': '.$e->userMessage()]);
        } catch (ApprovalNeededException $e) {
            // Nothing was changed; it is done the moment somebody approves.
            $parts = Part::whereIn('id', array_column($data['lines'], 'part_id'))->pluck('part_number')->take(3)->join(', ');
            app(ApprovalService::class)->ask('stock_correction', (int) $data['branch_id'], "Stock correction: {$parts}", $e->amount, $user, null,
                ['reason_code' => $data['reason_code'], 'lines' => $data['lines'], 'notes' => $data['notes'] ?? null]);

            return redirect()->route('inventory.adjustments.index')
                ->with('warning', 'This correction is large, so it waits for approval. Stock has not changed yet. You will get a message.');
        }

        return redirect()->route('inventory.adjustments.index')
            ->with('success', "Correction {$adjustment->adjustment_number} saved. Stock is up to date.");
    }

    // ── Transfers ────────────────────────────────────────────────────────

    private function transfersQuery(Request $request): Builder
    {
        return $this->listApply(
            StockTransfer::seen()->with('fromBranch:id,name', 'toBranch:id,name', 'lines.part:id,part_number')
                ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
            $request,
            [
                'searchable' => ['transfer_number', 'notes', 'fromBranch.name', 'toBranch.name'],
                'sortable' => [
                    'transfer_number' => 'transfer_number', 'created_at' => 'created_at',
                    'status' => 'status', 'dispatched_at' => 'dispatched_at', 'received_at' => 'received_at',
                ],
                'dateColumn' => 'created_at',
                'defaultSort' => ['id' => 'desc'],
            ]
        );
    }

    /** The filtered transfer list as CSV or branded PDF (same filters as the grid). */
    public function exportTransfers(Request $request): HttpResponse
    {
        $rows = new ListRows($this->transfersQuery($request), fn (StockTransfer $t) => [
            $t->transfer_number, $t->fromBranch?->name, $t->toBranch?->name,
            ucwords(str_replace('_', ' ', $t->status)),
            $t->created_at?->toDateString(),
            $t->dispatched_at?->toDateString() ?? '—',
            $t->received_at?->toDateString() ?? '—',
            $t->lines->count(),
        ]);

        return ListExport::respond($request, 'stock-transfers', 'Move between branches',
            ['Transfer No', 'From', 'To', 'Status', 'Created', 'Dispatched', 'Received', 'Lines'], $rows);
    }

    public function transfers(Request $request): Response
    {
        return Inertia::render('Inventory/Transfers/Index', [
            'transfers' => $this->transfersQuery($request)
                ->pages(25)
                ->through(fn (StockTransfer $t) => [
                    'id' => $t->id,
                    'transfer_number' => $t->transfer_number,
                    'from_branch_id' => $t->from_branch_id,
                    'from' => $t->fromBranch?->name,
                    'to_branch_id' => $t->to_branch_id,
                    'to' => $t->toBranch?->name,
                    'status' => $t->status,
                    'lines' => $t->lines->map(fn ($l) => [
                        'part_id' => $l->part_id,
                        'part_number' => $l->part?->part_number,
                        'qty' => (float) $l->qty,
                    ])->values(),
                ]),
            'branches' => app(BranchContext::class)->choices(),
            'toBranches' => Branch::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'sisters' => app(Companies::class)->many() ? Branch::where('status', 'active')->pluck('id')->mapWithKeys(fn ($id) => [$id => app(SisterCompanies::class)->others((int) $id)]) : null,
            'filters' => $this->listFilters($request, ['status']),
        ]);
    }

    /** Read-only detail of a transfer; dispatch/receive actors come from the ledger entries it wrote. */
    public function showTransfer(StockTransfer $transfer): Response
    {
        $transfer->load([
            'fromBranch:id,name', 'toBranch:id,name', 'createdBy:id,name',
            'lines.part:id,part_number,description',
        ]);

        // The ledger is the audit trail: TRANSFER_OUT = dispatched, TRANSFER_IN = received.
        $actors = StockLedgerEntry::query()
            ->where('reference_type', StockTransfer::class)
            ->where('reference_id', $transfer->id)
            ->whereIn('transaction_type', ['TRANSFER_OUT', 'TRANSFER_IN'])
            ->get(['transaction_type', 'user_id'])
            ->groupBy('transaction_type')
            ->map(fn ($g) => $g->first()->user_id);
        $users = User::whereIn('id', $actors->filter()->values())->get(['id', 'name'])->keyBy('id');

        $journal = GlJournal::where('source_type', StockTransfer::class)
            ->where('source_id', $transfer->id)
            ->latest('id')
            ->first(['id', 'journal_number']);

        $lines = $transfer->lines->map(fn ($l) => [
            'id' => $l->id,
            'part_id' => $l->part_id,
            'part_number' => $l->part?->part_number,
            'description' => $l->part?->description,
            'qty' => (float) $l->qty,
            'unit_cost' => (float) $l->unit_cost,
            'line_value' => round((float) $l->qty * (float) $l->unit_cost, 2),
        ])->values();

        return Inertia::render('Inventory/Transfers/Show', [
            'transfer' => [
                'id' => $transfer->id,
                'transfer_number' => $transfer->transfer_number,
                'status' => $transfer->status,
                'notes' => $transfer->notes,
                'created_at' => $transfer->created_at?->toDateTimeString(),
                'dispatched_at' => $transfer->dispatched_at?->toDateTimeString(),
                'received_at' => $transfer->received_at?->toDateTimeString(),
                'from_branch_id' => $transfer->from_branch_id,
                'from' => $transfer->fromBranch?->name,
                'to_branch_id' => $transfer->to_branch_id,
                'to' => $transfer->toBranch?->name,
                'created_by_id' => $transfer->created_by,
                'created_by' => $transfer->createdBy?->name,
                'dispatched_by_id' => $actors->get('TRANSFER_OUT'),
                'dispatched_by' => $users->get($actors->get('TRANSFER_OUT'))?->name,
                'received_by_id' => $actors->get('TRANSFER_IN'),
                'received_by' => $users->get($actors->get('TRANSFER_IN'))?->name,
                'journal_id' => $journal?->id,
                'journal_number' => $journal?->journal_number,
                'sister' => app(SisterCompanies::class)->others((int) $transfer->from_branch_id)[$transfer->to_branch_id] ?? null,
                'sold' => $transfer->salesDocument?->only('id', 'document_number', 'total_incl'),
                'bought' => $transfer->purchaseOrder?->only('id', 'po_number'),
                'lines' => $lines,
                'total_value' => round((float) $lines->sum('line_value'), 2),
            ],
        ]);
    }

    public function storeTransfer(Request $request, StockMovementService $service): RedirectResponse
    {
        $data = $request->validate([
            'from_branch_id' => ['required', 'exists:branches,id'],
            'to_branch_id' => ['required', 'exists:branches,id', 'different:from_branch_id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'send_now' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.part_id' => ['required', 'exists:parts,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
        ]);
        $sendNow = (bool) ($data['send_now'] ?? false);
        abort_if($sendNow && ! $request->user()->mayUse('inventory.transfers.dispatch'), 403);

        try {
            $transfer = DB::transaction(function () use ($service, $data, $request, $sendNow) {
                $transfer = $service->createTransfer((int) $data['from_branch_id'], (int) $data['to_branch_id'],
                    $data['lines'], $data['notes'] ?? null, $request->user()->id);

                return $sendNow ? $service->dispatchTransfer($transfer, $request->user()->id) : $transfer;
            });
        } catch (DomainException $e) {
            return back()->withErrors(['lines' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['lines' => $e->getMessage()]);
        }

        return redirect()->route('inventory.transfers.index')
            ->with('success', $sendNow
                ? "Stock move {$transfer->transfer_number} is on the way. The other branch must press Receive when it arrives."
                : "Stock move {$transfer->transfer_number} saved. Press Send when the goods leave.");
    }

    public function dispatchTransfer(Request $request, StockTransfer $transfer, StockMovementService $service): RedirectResponse
    {
        $this->worksAt($transfer->from_branch_id);
        $service->dispatchTransfer($transfer, $request->user()->id);

        return back()->with('success', "Stock move {$transfer->transfer_number} is on the way.");
    }

    public function receiveTransfer(Request $request, StockTransfer $transfer, StockMovementService $service): RedirectResponse
    {
        $this->worksAt($transfer->to_branch_id);
        $service->receiveTransfer($transfer, $request->user()->id);

        return back()->with('success', "Stock move {$transfer->transfer_number} received. Stock is up to date.");
    }

    /** The sending branch sends, the receiving branch receives. */
    private function worksAt(int $branchId): void
    {
        $mine = app(BranchContext::class)->reachable();
        abort_if($mine !== null && ! in_array($branchId, $mine, true), 403, 'Only somebody of that branch may do this.');
    }

    // ── Reorder ──────────────────────────────────────────────────────────

    public function reorder(Request $request, ReorderService $reorder): Response
    {
        // Orders are made for one branch, so its shelf only.
        $context = app(BranchContext::class);
        $branchId = $request->integer('branch_id') ?: $context->current()->id;

        return Inertia::render('Inventory/Reorder/Index', [
            'rows' => $reorder->belowReorder($branchId),
            'forCustomers' => $reorder->forCustomers($branchId),
            'forJobs' => $reorder->forJobs($branchId),
            'forRequests' => $reorder->forRequests($branchId),
            'branches' => app(BranchContext::class)->choices(),
            'suppliers' => Supplier::active()->orderBy('name')->get(['id', 'name']),
            'suppliedBy' => app(FeatureService::class)->enabled('stock.depot') ? Branch::find(Branch::whereKey($branchId)->value('supplied_by_id'))?->name : null,
            'filters' => ['branch_id' => $branchId],
        ]);
    }

    public function createReorderPos(Request $request, ReorderService $reorder): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.part_id' => ['required', 'exists:parts,id'],
            'rows.*.qty' => ['required', 'numeric', 'gt:0'],
            'rows.*.supplier_id' => ['required', 'exists:suppliers,id'],
            'rows.*.cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'rows.*.customer_line_id' => ['nullable', 'exists:sales_document_lines,id'],
            'rows.*.job_part_id' => ['nullable', 'exists:job_card_parts,id'],
            'rows.*.requisition_line_id' => ['nullable', 'exists:purchase_requisition_lines,id'],
        ]);

        try {
            $pos = $reorder->createOrders((int) $data['branch_id'], $data['rows'], $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['rows' => $e->getMessage()]);
        }

        $redirect = $pos->count() === 1
            ? redirect()->route('purchasing.orders.show', $pos->first())
            : redirect()->route('purchasing.orders.index');

        return $redirect->with(...PlaceOrder::say($pos));
    }

    /** Set/replace the preferred supplier for a part (approved-suppliers list). */
    public function setPreferredSupplier(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'supplier_id' => ['required', 'exists:suppliers,id'],
        ]);

        ApprovedSupplier::where('part_id', $data['part_id'])->update(['is_preferred' => false]);
        ApprovedSupplier::updateOrCreate(
            ['part_id' => $data['part_id'], 'supplier_id' => $data['supplier_id']],
            ['is_preferred' => true]
        );

        return back()->with('success', 'Preferred supplier set.');
    }

    /** Set reorder point/qty inline from the reorder or stock screens. */
    public function updateReorderLevels(Request $request, StockLevel $level): RedirectResponse
    {
        $data = $request->validate([
            'reorder_point' => ['required', 'numeric', 'gte:0'],
            'reorder_qty' => ['required', 'numeric', 'gte:0'],
        ]);

        $before = $level->only('reorder_point', 'reorder_qty');
        $level->update($data);
        app(AuditLogService::class)->record('stock.lowest_quantity', $level, $before, $level->only('reorder_point', 'reorder_qty'), $level->part?->part_number);

        return back()->with('success', 'Lowest quantities updated.');
    }
}
