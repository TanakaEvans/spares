<?php

namespace App\Services;

use App\Models\VatReturn;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * VAT returns (Module 7.6). Output VAT (2210) less Input VAT (2220) over a
 * period, computed live from posted journals — never from cached values, so a
 * return always reconciles to the ledger it reports on.
 */
class VatReturnService
{
    public function __construct(private readonly Companies $companies) {}

    /** Movement on a VAT account within a period, in its natural direction. */
    private function movement(string $accountCode, string $from, string $to): float
    {
        $row = DB::table('gl_journal_lines as l')
            ->join('gl_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('gl_accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('j.status', ['posted', 'reversed']) // a reversed journal and its reversal cancel out only when both count
            ->tap(fn ($q) => Companies::within($q, 'j.branch_id', $this->companies->branchesOnScreen())) // a return is of one company
            ->where('a.account_code', $accountCode)
            ->fromDay('j.journal_date', $from)
            ->untilDay('j.journal_date', $to)
            ->selectRaw('COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c')
            ->first();

        // 2210 is credit-normal (output), 2220 debit-normal (input).
        return $accountCode === Books::VAT_OUTPUT
            ? round((float) $row->c - (float) $row->d, 2)
            : round((float) $row->d - (float) $row->c, 2);
    }

    public function compute(string $from, string $to): array
    {
        $output = $this->movement(Books::VAT_OUTPUT, $from, $to);
        $input = $this->movement(Books::VAT_INPUT, $from, $to);

        return [
            'period_start' => $from,
            'period_end' => $to,
            'accounts' => ['output' => Books::VAT_OUTPUT, 'input' => Books::VAT_INPUT],
            'output_vat' => $output,
            'input_vat' => $input,
            'net_payable' => round($output - $input, 2),
            'sales' => $sales = $this->sales($from, $to),
            // Kept deposits, corrections by journal and the like: in the books, not on an invoice.
            'other_output' => round($output - array_sum(array_column($sales, 'vat')), 2),
        ];
    }

    /**
     * Sales less returns for each VAT type and rate, from the invoices themselves.
     *
     * @return list<array{type:string, rate:float, excl:float, vat:float}>
     */
    private function sales(string $from, string $to): array
    {
        return DB::table('sales_document_lines as l')
            ->join('sales_documents as d', 'd.id', '=', 'l.document_id')
            ->join('gl_journals as j', 'j.id', '=', 'd.gl_journal_id') // its day in the books: a late slip of a closed month counts in this one
            ->when($this->companies->branchesOnScreen(), fn ($q, $of) => $q->whereIn('d.branch_id', $of))
            ->whereIn('d.document_type', ['invoice', 'credit_note'])
            ->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $to)
            ->groupBy('l.vat_type', 'l.vat_rate')->orderByDesc('l.vat_rate')->orderByDesc('l.vat_type')
            ->selectRaw("l.vat_type t, l.vat_rate r, SUM(CASE WHEN d.document_type = 'invoice' THEN l.line_total_excl ELSE -l.line_total_excl END) e, SUM(CASE WHEN d.document_type = 'invoice' THEN l.vat_amount ELSE -l.vat_amount END) v")
            ->get()->map(fn ($r) => ['type' => $r->t, 'rate' => (float) $r->r, 'excl' => round((float) $r->e, 2), 'vat' => round((float) $r->v, 2)])->all();
    }

    public function generate(string $from, string $to, ?int $userId = null): VatReturn
    {
        $c = $this->compute($from, $to);

        return VatReturn::create([
            'company_id' => $this->companies->onScreen()?->id,
            'reference' => 'VAT-'.Carbon::parse($from)->format('Ym'),
            'period_start' => $from,
            'period_end' => $to,
            'output_vat' => $c['output_vat'],
            'input_vat' => $c['input_vat'],
            'net_payable' => $c['net_payable'],
            'status' => 'draft',
            'prepared_by' => $userId,
        ]);
    }
}
