<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\StockTransfer;
use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * All companies of the owner as if they were one (docs/modules/10-system-administration/10.14-companies.md › Group report).
 * What they sold to and owe each other is taken out, and so is the profit on goods that are still in the group.
 */
class GroupReportService
{
    public function __construct(private readonly Companies $companies, private readonly LedgerReportService $ledger, private readonly BranchContext $context) {}

    /** @return array<string,mixed> */
    public function for(string $from, string $to): array
    {
        $rows = $this->companies->all()->map(function (Company $c) use ($from, $to) {
            $of = $this->companies->branches($c->id);
            $made = $this->ledger->incomeStatement($from, $to, $of);
            $has = $this->ledger->balanceSheet($to, $of);

            return ['id' => $c->id, 'name' => $c->trading_name ?: $c->name, 'income' => $made['total_revenue'], 'costs' => $made['total_expense'], 'profit' => $made['net_profit'],
                'assets' => $has['total_assets'], 'debts' => $has['total_liabilities'], 'own' => $has['total_equity']];
        })->values();

        $sold = $this->sold($from, $to);
        $inGroup = $this->stillInTheGroup($to);
        $before = $this->stillInTheGroup(Carbon::parse($from)->subDay()->toDateString());
        $kept = round($inGroup['profit'] - $before['profit'], 2); // profit made on goods that no customer bought yet
        $between = $this->owed($to);
        $difference = round($between['debtors'] - $between['creditors'] - $inGroup['way_cost'] - $inGroup['way_profit'] - $inGroup['way_vat'], 2);

        $taken = ['income' => -$sold, 'costs' => round($kept - $sold, 2), 'profit' => -$kept,
            'assets' => round(-$between['debtors'] - $inGroup['shelf_profit'] + $inGroup['way_cost'] + $inGroup['way_vat'] + $difference, 2),
            'debts' => -$between['creditors'], 'own' => -$inGroup['profit']];
        $group = collect($taken)->map(fn ($v, $k) => round($rows->sum($k) + $v, 2))->all();

        return ['from' => $from, 'to' => $to, 'companies' => $rows, 'taken' => $taken, 'group' => $group, 'difference' => $difference,
            'why' => ['sold' => $sold, 'debtors' => $between['debtors'], 'creditors' => $between['creditors'], 'profit_on_shelf' => $inGroup['shelf_profit'], 'way_cost' => $inGroup['way_cost'], 'way_vat' => $inGroup['way_vat'], 'way_profit' => $inGroup['way_profit']],
            'balances' => abs($group['assets'] - $group['debts'] - $group['own']) < 0.01];
    }

    /** What companies sold each other, less what came back, without VAT. */
    private function sold(string $from, string $to): float
    {
        return round((float) DB::table('sales_documents as d')->join('customers as c', 'c.id', '=', 'd.customer_id')->join('gl_journals as j', 'j.id', '=', 'd.gl_journal_id')
            ->whereNotNull('c.sister_company_id')->whereIn('d.document_type', ['invoice', 'credit_note'])->where('d.status', 'posted')->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $to)
            ->selectRaw("SUM(CASE WHEN d.document_type = 'invoice' THEN d.subtotal_excl ELSE -d.subtotal_excl END) as n")->value('n'), 2);
    }

    /** @return array{debtors:float,creditors:float} what sisters owe each other at the end of this day, as each side has it */
    public function owed(string $day): array
    {
        $customers = Customer::whereNotNull('sister_company_id')->pluck('id');
        $suppliers = Supplier::whereNotNull('sister_company_id')->pluck('id');
        $sum = fn ($q, string $date, string $amount) => (float) $q->untilDay($date, $day)->sum($amount);
        $debtors = $sum(DB::table('sales_payments as p')->join('sales_documents as d', 'd.id', '=', 'p.document_id')->where('p.method', 'account')->where('d.document_type', 'invoice')->where('d.status', 'posted')->whereIn('d.customer_id', $customers), 'd.document_date', 'p.amount')
            - $sum(DB::table('sales_documents')->where('document_type', 'credit_note')->where('status', 'posted')->where('credit_mode', 'account')->whereIn('customer_id', $customers), 'document_date', 'total_incl')
            - $sum(DB::table('customer_receipts')->whereIn('customer_id', $customers), 'receipt_date', 'amount');
        $creditors = $sum(DB::table('supplier_invoices as i')->join('gl_journals as j', 'j.id', '=', 'i.gl_journal_id')->where('i.status', 'posted')->whereIn('i.supplier_id', $suppliers), 'j.journal_date', 'i.total')
            - $sum(DB::table('supplier_returns as r')->join('gl_journals as j', 'j.id', '=', 'r.gl_journal_id')->where('r.status', 'credited')->whereIn('r.supplier_id', $suppliers), 'j.journal_date', 'r.credit_total')
            - $sum(DB::table('supplier_payments')->whereIn('supplier_id', $suppliers), 'payment_date', 'amount');

        return ['debtors' => round($debtors, 2), 'creditors' => round($creditors, 2)];
    }

    /**
     * Goods a company bought from a sister and still has, and goods between them. Of a part, the pieces that
     * came last are taken to be the ones still there.
     *
     * @return array{shelf_profit:float,way_cost:float,way_profit:float,way_vat:float,profit:float}
     */
    public function stillInTheGroup(string $day): array
    {
        $moves = StockTransfer::whereNotNull('sales_document_id')->untilDay('dispatched_at', $day)->with('lines', 'salesDocument:id,vat_amount')->orderByDesc('received_at')->orderByDesc('id')->get();
        [$here, $way] = $moves->partition(fn (StockTransfer $t) => $t->received_at !== null && $t->received_at->toDateString() <= $day);
        $profit = fn ($line) => (float) $line->price - (float) $line->unit_cost;

        $onShelf = 0.0;
        foreach ($here->groupBy(fn (StockTransfer $t) => $this->companies->idOf((int) $t->to_branch_id)) as $company => $came) {
            $lines = $came->flatMap->lines;
            $left = $this->stockOn($lines->pluck('part_id')->unique(), $this->companies->branches((int) $company), $day);
            foreach ($lines as $line) {
                $n = min((float) $line->qty, max(0.0, $left[$line->part_id] ?? 0.0));
                $left[$line->part_id] = ($left[$line->part_id] ?? 0.0) - $n;
                $onShelf += $n * $profit($line);
            }
        }
        $lines = $way->flatMap->lines;
        $wayProfit = round($lines->sum(fn ($l) => (float) $l->qty * $profit($l)), 2);

        return ['shelf_profit' => round($onShelf, 2), 'way_cost' => round($lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_cost), 2), 'way_profit' => $wayProfit,
            'way_vat' => round((float) $way->sum(fn ($t) => (float) $t->salesDocument->vat_amount), 2), 'profit' => round($onShelf + $wayProfit, 2)];
    }

    /** @return array<int, float> pieces of each part at the end of this day */
    private function stockOn(Collection $parts, array $branches, string $day): array
    {
        return $parts->chunk(500)->flatMap(fn ($some) => DB::table('stock_ledger')->whereIn('part_id', $some->values())->whereIn('branch_id', $branches)->untilDay('created_at', $day)
            ->groupBy('part_id')->selectRaw('part_id, SUM(qty) as n')->get())->mapWithKeys(fn ($r) => [$r->part_id => (float) $r->n])->all();
    }
}
