<?php

namespace App\Services;

use App\Models\JobCard;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\SalesDocument;
use App\Models\SupplierReturn;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Checks every stock movement against the document that caused it, both ways:
 * a document without its movement and a movement without its document.
 * Reads only. Worked out in the database, so it stays quick as the history grows.
 */
class StockReconciliation
{
    public function __construct(private readonly StockLedgerService $stock) {}

    /** @return Collection<int, array{check:string, part_id:int, branch_id:int, document:?string, document_id:?int, expected:float, found:float}> */
    public function problems(int|array|null $branch = null): Collection
    {
        $all = collect();

        foreach ($this->checks() as [$check, $paper, $expected, $moved, $onlyTooMuch]) {
            $rows = DB::query()->fromSub($expected->unionAll($moved), 'u')
                ->when($branch, fn ($q) => $q->whereIn('b', (array) $branch))
                ->groupBy('doc', 'p', 'b')
                ->selectRaw('doc, p, b, SUM(e) as expected, SUM(m) as found')
                // A returned part need not go back on the shelf, so for returns only too much is wrong.
                ->havingRaw($onlyTooMuch ? 'SUM(m) - SUM(e) >= 0.005' : 'ABS(SUM(m) - SUM(e)) >= 0.005')
                ->get();

            foreach ($rows as $r) {
                $all->push(['check' => $check, 'part_id' => (int) $r->p, 'branch_id' => (int) $r->b, 'document' => $paper, 'document_id' => (int) $r->doc, 'expected' => round((float) $r->expected, 2), 'found' => round((float) $r->found, 2)]);
            }
        }

        foreach ($this->stock->verifyIntegrity($branch) as $r) {
            $all->push(['check' => 'The quantity on hand is not the sum of its history', 'part_id' => $r['part_id'], 'branch_id' => $r['branch_id'], 'document' => null, 'document_id' => null, 'expected' => $r['ledger'], 'found' => $r['cached']]);
        }

        return $all->concat($this->brokenHistory($branch))->values();
    }

    /** Each line of the history says what was left after it. A line that was changed or taken out shows here. */
    private function brokenHistory(int|array|null $branch): Collection
    {
        $lines = DB::table('stock_ledger')->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))
            ->selectRaw('id, part_id, branch_id, qty, running_balance, LAG(running_balance) OVER (PARTITION BY part_id, branch_id ORDER BY id) as before_it');

        return DB::query()->fromSub($lines, 'x')->whereRaw('ABS(running_balance - COALESCE(before_it, 0) - qty) >= 0.005')->orderBy('id')->get()
            ->map(fn ($r) => ['check' => 'The history was changed or a line is missing', 'part_id' => (int) $r->part_id, 'branch_id' => (int) $r->branch_id, 'document' => null, 'document_id' => null,
                'expected' => round((float) $r->before_it + (float) $r->qty, 2), 'found' => round((float) $r->running_balance, 2)]);
    }

    /** @return list<array{0:string, 1:string, 2:Builder, 3:Builder, 4:bool}> check, kind of document, expected, moved, only too much is wrong */
    private function checks(): array
    {
        // Workshop invoices take no stock: the job card did when the part was handed over.
        $invoices = fn () => DB::table('sales_documents as d')->join('sales_document_lines as l', 'l.document_id', '=', 'd.id')
            ->whereNotNull('l.part_id')->whereNotNull('d.posted_at');
        $sold = $invoices()->where('d.document_type', 'invoice')
            ->whereNotIn('d.id', DB::table('job_cards')->whereNotNull('sales_document_id')->select('sales_document_id'));
        $credited = $invoices()->where('d.document_type', 'credit_note');

        $job = DB::table('job_cards as d')->join('job_card_parts as l', 'l.job_card_id', '=', 'd.id')->whereNotNull('l.part_id')->where('l.status', 'issued');
        $grn = DB::table('goods_received_notes as d')->join('grn_lines as l', 'l.grn_id', '=', 'd.id')->join('purchase_order_lines as o', 'o.id', '=', 'l.po_line_id')->whereNotNull('d.posted_at');
        $adjusted = DB::table('stock_adjustments as d')->join('stock_adjustment_lines as l', 'l.adjustment_id', '=', 'd.id')->where('d.status', 'posted');
        // Goods to a sister company are a sale and a purchase, checked as those.
        $moves = fn () => DB::table('stock_transfers as d')->join('stock_transfer_lines as l', 'l.transfer_id', '=', 'd.id')->whereNull('d.sales_document_id');
        $returned = DB::table('supplier_returns as d')->join('supplier_return_lines as l', 'l.return_id', '=', 'd.id')->whereNotNull('d.shipped_at');

        return [
            ['Sold on an invoice, but stock does not show it', 'invoice', $this->expected($sold, 'd.branch_id', 'l.qty'), $this->moved(SalesDocument::class, ['SALE'], -1), false],
            ['More put back than the return shows', 'credit_note', $this->expected($credited, 'd.branch_id', 'l.qty'), $this->moved(SalesDocument::class, ['RETURN_IN'], 1), true],
            ['Parts on the job card and stock taken differ', 'job', $this->expected($job, 'd.branch_id', 'l.qty'), $this->moved(JobCard::class, ['JOB_CARD_OUT', 'RETURN_IN'], -1), false],
            ['Goods received and stock added differ', 'grn', $this->expected($grn, 'd.branch_id', 'ROUND((l.qty_received - l.qty_rejected) * o.buy_factor, 2)'), $this->moved('GoodsReceivedNote', ['PURCHASE_RECEIPT'], 1), false],
            ['Correction and stock differ', 'adjustment', $this->expected($adjusted, 'd.branch_id', "CASE WHEN l.direction = 'in' THEN l.qty ELSE -l.qty END"), $this->moved(StockAdjustment::class, ['ADJUSTMENT_IN', 'ADJUSTMENT_OUT'], 1), false],
            ['Sent to a branch and stock taken differ', 'transfer', $this->expected($moves()->whereNotNull('d.dispatched_at'), 'd.from_branch_id', 'l.qty'), $this->moved(StockTransfer::class, ['TRANSFER_OUT'], -1), false],
            ['Received from a branch and stock added differ', 'transfer', $this->expected($moves()->whereNotNull('d.received_at'), 'd.to_branch_id', 'l.qty'), $this->moved(StockTransfer::class, ['TRANSFER_IN'], 1), false],
            ['Sent back to a supplier and stock taken differ', 'supplier_return', $this->expected($returned, 'd.branch_id', 'l.qty'), $this->moved(SupplierReturn::class, ['RETURN_OUT'], -1), false],
        ];
    }

    private function expected(Builder $lines, string $branch, string $qty): Builder
    {
        return $lines->selectRaw("d.id as doc, l.part_id as p, {$branch} as b, {$qty} as e, 0 as m");
    }

    private function moved(string $reference, array $types, int $sign): Builder
    {
        return DB::table('stock_ledger')->where('reference_type', $reference)->whereIn('transaction_type', $types)
            ->selectRaw("reference_id as doc, part_id as p, branch_id as b, 0 as e, qty * {$sign} as m");
    }

    /**
     * Per part and branch, for a time: what there was, what came and went, what is left.
     * Only parts that had stock or moved.
     */
    public function rollForward(string $from, string $to, int|array|null $branch = null): Builder
    {
        $start = $from.' 00:00:00';
        $sum = fn (array $types, string $as, int $sign = 1) => 'SUM(CASE WHEN created_at >= ? AND transaction_type IN ('.implode(',', array_fill(0, count($types), '?')).") THEN qty * {$sign} ELSE 0 END) as {$as}";
        $columns = [
            'received' => [['PURCHASE_RECEIPT', 'OPENING_BALANCE'], 1], 'sold' => [['SALE'], -1], 'used' => [['JOB_CARD_OUT'], -1], 'came_back' => [['RETURN_IN'], 1],
            'sent_back' => [['RETURN_OUT'], -1], 'corrected' => [['ADJUSTMENT_IN', 'ADJUSTMENT_OUT'], 1], 'transferred' => [['TRANSFER_IN', 'TRANSFER_OUT'], 1], 'kits' => [['ASSEMBLY_IN', 'ASSEMBLY_OUT'], 1],
        ];

        $query = DB::table('stock_ledger')->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))
            ->where('created_at', '<=', $to.' 23:59:59')->groupBy('part_id', 'branch_id')
            ->selectRaw('part_id, branch_id, SUM(CASE WHEN created_at < ? THEN qty ELSE 0 END) as opening, SUM(qty) as closing', [$start]);
        foreach ($columns as $as => [$types, $sign]) {
            $query->selectRaw($sum($types, $as, $sign), [$start, ...$types]);
        }

        return $query;
    }
}
