<?php

namespace App\Platform\Services;

use App\Models\Customer;
use App\Models\Supplier;
use App\Services\LedgerReportService;
use Illuminate\Support\Facades\DB;

/** The figures that must be equal, to the cent, before and after a business is moved. */
class BooksComparison
{
    /** @return array<string, string> */
    public function figures(): array
    {
        $out = [];
        foreach (DB::table('gl_journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.account_id')
            ->groupBy('a.account_code')->orderBy('a.account_code')->selectRaw('a.account_code, sum(l.debit) - sum(l.credit) as bal')->get() as $row) {
            $out['account '.$row->account_code] = number_format((float) $row->bal, 2, '.', '');
        }
        $out['stock value'] = number_format((float) DB::table('stock_levels')->sum(DB::raw('qty_on_hand * average_cost')), 2, '.', '');
        $out['debtors'] = number_format(array_sum(Customer::balances()), 2, '.', '');
        $out['creditors'] = number_format(array_sum(Supplier::balances()), 2, '.', '');
        foreach (['parts', 'customers', 'suppliers', 'sales_documents', 'stock_ledger', 'gl_journals', 'auth_users'] as $table) {
            $out["rows {$table}"] = (string) DB::table($table)->count();
        }

        return $out;
    }
}
