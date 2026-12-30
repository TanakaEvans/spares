<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Models\Currency;
use App\Models\SalesDocument;
use App\Services\PartTax;
use App\Services\PayWayService;
use App\Services\SettingsService;

/**
 * Our invoices and returns as fiscal sales. Called last inside their posting, so
 * the sale and its receipt exist together or not at all.
 */
class FiscalDocuments
{
    public function __construct(private readonly FiscalService $fiscal, private readonly PartTax $tax, private readonly PayWayService $ways, private readonly SettingsService $settings) {}

    public function seal(SalesDocument $doc): ?FiscalReceipt
    {
        if (! FiscalDevice::where('branch_id', $doc->branch_id)->first()?->counts()) {
            return null;
        }
        $original = null;
        if ($doc->document_type === 'credit_note') {
            $original = $this->of($doc->parent_id);
            if ($original === null) {
                return null; // the sale was made before fiscal receipts began
            }
        }
        $doc->loadMissing('lines', 'payments.way', 'customer');

        // A deposit for an old unit is not a sale: it is held for the customer and carries no VAT.
        $sold = round((float) $doc->total_incl - (float) $doc->deposits_total, 2);
        if ($sold <= 0) {
            return null; // nothing is paid, so the tax office has no receipt for it
        }
        $rate = $doc->currency ? (float) $doc->exchange_rate : 1.0;
        $total = round($sold * $rate, 2);
        if ($original) {
            $left = round((float) $original->total + (float) FiscalReceipt::where('original_id', $original->id)->sum('total'), 2);
            // Several returns, each changed to ZiG by itself, may come out a few cents above the sale.
            $total = $total > $left && $total - $left < 0.02 * $rate ? $left : $total;
        }

        $lines = $doc->lines->filter(fn ($l) => (float) $l->line_total_incl != 0.0)->values();
        $parts = $this->tax->many($lines->pluck('part_id')->filter()->unique()->all());
        $work = $this->settings->get('tax.work_hs_code', $doc->branch_id);
        $amounts = $this->share($lines->map(fn ($l) => (float) $l->line_total_incl)->all(), $rate, $total);

        return $this->fiscal->seal($doc->branch_id, new FiscalSale(
            invoiceNo: $doc->document_number,
            currency: $doc->currency ?? Currency::where('is_base', true)->value('code'),
            lines: $lines->map(fn ($l, $i) => ['name' => $l->description, 'hs' => $l->part_id ? $parts[$l->part_id]['hs_code'] ?? null : $work, 'qty' => (float) $l->qty,
                'total' => $amounts[$i], 'vat' => $l->vat_type === 'exempt' ? null : (float) $l->vat_rate])->all(),
            payments: $this->payments($doc, $rate, $total),
            buyer: $doc->customer?->tin ? ['name' => $doc->customer->name, 'tin' => $doc->customer->tin, 'vat' => $doc->customer->vat_number] : null,
            original: $original,
            note: $original ? $doc->reason : null,
            a4: $original !== null || $doc->payments->contains('method', 'account') || $lines->contains('line_type', 'labour'),
            document: $doc,
        ));
    }

    public function of(?int $documentId): ?FiscalReceipt
    {
        return $documentId === null ? null : FiscalReceipt::where('document_type', (new SalesDocument)->getMorphClass())->where('document_id', $documentId)->first();
    }

    /** @return list<array{type:string, amount:float}> what was paid for the goods, without a deposit for an old unit */
    private function payments(SalesDocument $doc, float $rate, float $total): array
    {
        if ($doc->document_type === 'credit_note') {
            return [['type' => $doc->credit_mode === 'refund_cash' ? 'Cash' : 'Credit', 'amount' => $total]];
        }
        $deposit = (float) $doc->deposits_total;
        $rows = [];
        foreach ($doc->payments->sortBy(fn ($p) => $p->method === 'cash' ? 0 : 1) as $p) { // the deposit is given back in cash, so cash paid it
            $off = min($deposit, (float) $p->amount);
            $deposit = round($deposit - $off, 2);
            if ((float) $p->amount - $off > 0.004) {
                $rows[] = ['type' => $this->ways->fiscalType($p->way, $p->method), 'amount' => round((float) $p->amount - $off, 2)];
            }
        }
        foreach ($this->share(array_column($rows, 'amount'), $rate, $total) as $i => $amount) {
            $rows[$i]['amount'] = $amount;
        }

        return $rows;
    }

    /** Amounts in another currency that together are exactly the total; the largest one takes the odd cent. */
    private function share(array $amounts, float $rate, float $total): array
    {
        $new = array_map(fn ($a) => round($a * $rate, 2), $amounts);
        $odd = round($total - array_sum($new), 2);
        if ($odd != 0.0 && $new !== []) {
            $largest = array_search(max($new), $new, true);
            $new[$largest] = round($new[$largest] + $odd, 2);
        }

        return $new;
    }
}
