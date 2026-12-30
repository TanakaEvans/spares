<?php

namespace App\Services;

use App\Models\StockLedgerEntry;
use App\Models\StockLevel;
use App\Models\StockTransferLine;
use App\Support\Books;
use Illuminate\Support\Facades\DB;

/**
 * Go-live data migration (operations/data-migration.md): bring opening balances
 * that were loaded into the sub-ledgers (e.g. opening stock via
 * StockLedgerService) onto the GL, so control accounts reconcile from day one.
 * The contra is Opening Balance Equity (3300).
 */
class OpeningBalanceService
{
    public function __construct(private readonly GlPostingService $gl)
    {
    }

    /** Current physical stock value at AVCO. */
    /**
     * The books hold whole cents, the average cost has four decimals. So every movement can put the two up to half
     * a cent apart, one way or the other; together that grows with the root of their number: 0.32 after a thousand.
     * More than this is not rounding.
     */
    public function rounding(): float
    {
        return round(0.01 + 0.01 * sqrt((float) StockLedgerEntry::max('id')), 2);
    }

    public function stockValue(int|array|null $branchId = null): float
    {
        return round((float) StockLevel::when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))->sum(DB::raw('qty_on_hand * average_cost')), 2);
    }

    /**
     * Goods sent by one branch and not yet received by the other. They are on no
     * shelf, but the business still owns them and they are still in 1310. Not so
     * between two companies: there they were sold.
     */
    public function onTheWayValue(): float
    {
        return round((float) StockTransferLine::whereHas('transfer', fn ($q) => $q->where('status', 'dispatched')->whereNull('sales_document_id'))
            ->sum(DB::raw('qty * unit_cost')), 2);
    }

    /** The un-journalised portion of inventory = stock owned (shelves + on the way) − current 1310 balance. */
    public function inventoryGlGap(): float
    {
        return round($this->stockValue() + $this->onTheWayValue() - $this->gl->accountBalance(Books::STOCK), 2);
    }

    /**
     * Post the opening inventory journal so GL 1310 equals physical stock value.
     * DR/CR Inventory (1310) ↔ Opening Balance Equity (3300). Idempotent-safe:
     * only posts when there's a gap to close.
     */
    public function postOpeningInventory(?int $userId = null): ?\App\Models\GlJournal
    {
        $gap = $this->inventoryGlGap();
        if (abs($gap) < 0.01) {
            return null;
        }

        return DB::transaction(function () use ($gap, $userId) {
            $lines = $gap > 0
                ? [
                    ['account' => Books::STOCK, 'debit' => $gap, 'credit' => 0, 'description' => 'Opening inventory'],
                    ['account' => Books::OPENING, 'debit' => 0, 'credit' => $gap, 'description' => 'Opening balance equity'],
                ]
                : [
                    ['account' => Books::OPENING, 'debit' => abs($gap), 'credit' => 0, 'description' => 'Opening balance equity'],
                    ['account' => Books::STOCK, 'debit' => 0, 'credit' => abs($gap), 'description' => 'Opening inventory'],
                ];

            return $this->gl->post(
                journalType: 'opening',
                date: now(),
                description: 'Opening inventory balance (migration)',
                lines: $lines,
                reference: 'OPENING-STOCK',
                userId: $userId,
                fromSubLedger: true, // touches the inventory control account
            );
        });
    }
}
