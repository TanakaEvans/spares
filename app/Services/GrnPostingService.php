<?php

namespace App\Services;

use App\Exceptions\OverReceiptException;
use App\Models\GoodsReceivedNote;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Support\Books;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Receiving engine (Module 3.3, procure-to-pay workflow):
 * posts a draft GRN — stock in at PO cost (AVCO recalculates),
 * putaway bins, PO line/status updates, and the GL accrual
 * DR 1310 Inventory / CR 2120 GRN Accruals. Irreversible once posted.
 */
class GrnPostingService
{
    public function __construct(
        private readonly StockLedgerService $stock,
        private readonly GlPostingService $gl,
        private readonly NumberSequenceService $sequences,
        private readonly SettingsService $settings,
    ) {
    }

    /**
     * qty_received is everything that arrived, qty_rejected the part of it we do not keep.
     *
     * @param array $lines [['po_line_id'=>, 'qty_received'=>, 'qty_rejected'=>0,
     *                      'rejection_reason'=>null, 'bin_location_id'=>null], …]
     */
    public function receive(
        PurchaseOrder $po,
        array $lines,
        ?string $deliveryNoteNumber = null,
        ?int $userId = null,
        bool $overReceiptApproved = false,
        ?string $notes = null,
    ): GoodsReceivedNote {
        if (! $po->isReceivable()) {
            throw new InvalidArgumentException("Order {$po->po_number} is {$po->status} and cannot be received against.");
        }

        $poLines = $po->lines()->get()->keyBy('id');
        $tolerance = (float) $this->settings->get('purchasing.grn_over_receive_tolerance_pct');

        // Validate every line BEFORE writing anything.
        foreach ($lines as $line) {
            $poLine = $poLines[$line['po_line_id']] ?? null;
            if ($poLine === null) {
                throw new InvalidArgumentException('Goods received line references a line not on this order.');
            }

            $qty = (float) ($line['qty_received'] ?? 0);
            $rejected = (float) ($line['qty_rejected'] ?? 0);

            if ($rejected > 0 && trim((string) ($line['rejection_reason'] ?? '')) === '') {
                throw new InvalidArgumentException(
                    "A rejection reason is required for {$poLine->part->part_number} ({$rejected} rejected)."
                );
            }

            if ($qty <= 0 && $rejected <= 0) {
                continue;
            }

            if ($rejected > $qty) {
                throw new InvalidArgumentException("{$poLine->part->part_number}: {$rejected} rejected, but only {$qty} arrived. Rejected goods are part of what arrived.");
            }

            $newTotal = (float) $poLine->qty_received + $qty - $rejected;
            $allowed = (float) $poLine->qty_ordered * (1 + $tolerance / 100);

            if ($newTotal > $allowed + 0.001 && ! $overReceiptApproved) {
                throw new OverReceiptException(
                    $poLine->part->part_number,
                    (float) $poLine->qty_ordered,
                    $newTotal,
                    $tolerance
                );
            }
        }

        return DB::transaction(function () use ($po, $lines, $poLines, $deliveryNoteNumber, $userId, $notes) {
            $grn = GoodsReceivedNote::create([
                'grn_number' => $this->sequences->next('grn', $po->branch_id),
                'po_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'branch_id' => $po->branch_id,
                'received_by' => $userId,
                'received_date' => now()->toDateString(),
                'status' => 'posted',
                'delivery_note_number' => $deliveryNoteNumber,
                'notes' => $notes,
                'posted_at' => now(),
            ]);

            $acceptedValue = 0.0;

            foreach ($lines as $line) {
                $poLine = $poLines[$line['po_line_id']];
                $qty = (float) ($line['qty_received'] ?? 0);
                $rejected = (float) ($line['qty_rejected'] ?? 0);

                if ($qty <= 0 && $rejected <= 0) {
                    continue;
                }

                $grn->lines()->create([
                    'po_line_id' => $poLine->id,
                    'part_id' => $poLine->part_id,
                    'qty_received' => $qty,
                    'qty_rejected' => $rejected,
                    'rejection_reason' => $line['rejection_reason'] ?? null,
                    'unit_cost' => $poLine->unit_cost,
                    'bin_location_id' => $line['bin_location_id'] ?? null,
                ]);

                $accepted = round($qty - $rejected, 2);
                if ($accepted > 0) {
                    // Rejected goods never enter stock, are not paid for, and stay open on the order. Bought by the drum, kept by the litre.
                    $factor = max(0.000001, (float) $poLine->buy_factor);
                    $units = round($accepted * $factor, 2);
                    $this->stock->post(
                        $poLine->part_id,
                        $po->branch_id,
                        'PURCHASE_RECEIPT',
                        $units,
                        (float) $poLine->unit_cost / $factor,
                        'GoodsReceivedNote',
                        $grn->id,
                        null,
                        $userId,
                    );

                    if (! empty($line['bin_location_id'])) {
                        StockLevel::where('part_id', $poLine->part_id)
                            ->where('branch_id', $po->branch_id)
                            ->whereNull('bin_location_id')
                            ->update(['bin_location_id' => $line['bin_location_id']]);
                    }

                    $poLine->update(['qty_received' => (float) $poLine->qty_received + $accepted]);
                    $acceptedValue += round($accepted * (float) $poLine->unit_cost, 2);
                    app(SpecialOrderService::class)->arrived($poLine, $units);
                    app(JobPartsService::class)->arrived($poLine, $units);
                }
            }

            if ($acceptedValue > 0) {
                $journal = $this->gl->post(
                    journalType: 'purchase',
                    date: now(),
                    description: "GRN {$grn->grn_number} — {$po->supplier->name}",
                    lines: [
                        ['account' => Books::STOCK, 'debit' => $acceptedValue, 'credit' => 0, 'description' => 'Stock received'],
                        ['account' => Books::RECEIVED_NOT_INVOICED, 'debit' => 0, 'credit' => $acceptedValue, 'description' => 'Received not invoiced'],
                    ],
                    reference: $grn->grn_number,
                    sourceType: GoodsReceivedNote::class,
                    sourceId: $grn->id,
                    branch: $po->branch_id,
                    userId: $userId,
                    fromSubLedger: true,
                );

                $grn->update(['gl_journal_id' => $journal->id]);
            }

            $po->refreshReceivingStatus();
            app(RequisitionService::class)->arrived($grn);

            return $grn->fresh('lines');
        });
    }
}
