<?php

namespace App\Services;

use App\Models\GlAccount;
use App\Models\GlYear;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only financial reporting over the posted ledger (Modules 7.2/7.7).
 * Every figure comes from the lines, or from their totals per day (BookTotals),
 * which System check proves to be the same.
 */
class LedgerReportService
{
    private const MOST_LINES = 2000;

    public function __construct(private readonly BookTotals $totals) {}

    /**
     * Debit/credit totals per account between two dates (inclusive), excluding
     * voided/reversed journals. Returns [account_id => ['debit'=>, 'credit'=>]].
     *
     * @param  list<int>|null  $accounts
     */
    public function balancesByAccount(?string $from, string $to, int|array|null $branchId = null, ?array $accounts = null): array
    {
        return array_map(fn ($s) => ['debit' => $s['debit'], 'credit' => $s['credit']], $this->totals->sums($from, $to, $branchId, $accounts));
    }

    /**
     * Balances at the end of a day. Income and costs begin at nothing in each financial year;
     * the result of the years before is in retained earnings. So a year needs no closing entries.
     *
     * @return array<int, array{debit:float,credit:float}>
     */
    private function balancesAt(string $to, int|array|null $branchId): array
    {
        $balances = $this->balancesByAccount(null, $to, $branchId);
        $start = $this->yearStart($to, $branchId);
        $results = GlAccount::whereIn('type', ['revenue', 'expense'])->pluck('id')->all();
        $before = $start ? $this->balancesByAccount(null, $start->copy()->subDay()->toDateString(), $branchId, $results) : [];
        if ($before === []) {
            return $balances;
        }
        $net = 0.0;
        foreach ($before as $id => $sum) {
            $balances[$id] = ['debit' => round($balances[$id]['debit'] - $sum['debit'], 2), 'credit' => round($balances[$id]['credit'] - $sum['credit'], 2)];
            $net += $sum['credit'] - $sum['debit'];
        }
        $retained = GlAccount::where('account_code', Books::RETAINED)->value('id');
        $balances[$retained] ??= ['debit' => 0.0, 'credit' => 0.0];
        $balances[$retained][$net >= 0 ? 'credit' : 'debit'] += round(abs($net), 2);

        return $balances;
    }

    /** The first day of the financial year that this day is in. */
    public function yearStart(string $day, int|array|null $branchId): ?Carbon
    {
        $company = $branchId ? app(Companies::class)->idOf((int) (((array) $branchId)[0])) : null;

        return GlYear::ofCompany($company)->untilDay('start_date', $day)->orderByDesc('start_date')->first()?->start_date?->copy();
    }

    /** Signed balance in the account's natural direction (positive = normal side). */
    public function naturalBalance(GlAccount $account, float $debit, float $credit): float
    {
        $net = $debit - $credit;

        return $account->normal_balance === 'debit' ? round($net, 2) : round(-$net, 2);
    }

    /**
     * Balance in the SECTION's convention (not the account's own), so contra
     * accounts net correctly on statements: assets/expenses are debit-positive,
     * liabilities/equity/revenue are credit-positive.
     */
    private function sectionBalance(string $type, float $debit, float $credit): float
    {
        return in_array($type, ['asset', 'expense'], true)
            ? round($debit - $credit, 2)
            : round($credit - $debit, 2);
    }

    /** Trial balance as at $to: every account with a movement, debit/credit columns. */
    public function trialBalance(string $to, int|array|null $branchId = null): array
    {
        $balances = $this->balancesAt($to, $branchId);
        $accounts = GlAccount::orderBy('account_code')->get();

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($accounts as $account) {
            $bal = $balances[$account->id] ?? null;
            if ($bal === null) {
                continue;
            }
            $net = round($bal['debit'] - $bal['credit'], 2);
            if (abs($net) < 0.005) {
                continue;
            }
            $debit = $net > 0 ? $net : 0.0;
            $credit = $net < 0 ? -$net : 0.0;
            $totalDebit += $debit;
            $totalCredit += $credit;

            $rows[] = [
                'account_code' => $account->account_code,
                'name' => $account->name,
                'type' => $account->type,
                'debit' => $debit,
                'credit' => $credit,
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }

    /** Income statement for a date range: revenue − expenses = net profit. */
    public function incomeStatement(string $from, string $to, int|array|null $branchId = null): array
    {
        $balances = $this->balancesByAccount($from, $to, $branchId);
        $accounts = GlAccount::whereIn('type', ['revenue', 'expense'])->orderBy('account_code')->get();

        $revenue = [];
        $expenses = [];
        $totalRevenue = 0.0;
        $totalExpense = 0.0;

        foreach ($accounts as $account) {
            $bal = $balances[$account->id] ?? null;
            if ($bal === null) {
                continue;
            }
            $amount = $this->sectionBalance($account->type, $bal['debit'], $bal['credit']);
            if (abs($amount) < 0.005) {
                continue;
            }
            $line = ['account_code' => $account->account_code, 'name' => $account->name, 'category' => $account->category, 'amount' => $amount];

            if ($account->type === 'revenue') {
                $revenue[] = $line;
                $totalRevenue += $amount;
            } else {
                $expenses[] = $line;
                $totalExpense += $amount;
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'total_revenue' => round($totalRevenue, 2),
            'total_expense' => round($totalExpense, 2),
            'net_profit' => round($totalRevenue - $totalExpense, 2),
        ];
    }

    /** Balance sheet as at $to. The result of this financial year stands on its own line. */
    public function balanceSheet(string $to, int|array|null $branchId = null): array
    {
        $balances = $this->balancesAt($to, $branchId);
        $accounts = GlAccount::orderBy('account_code')->get()->keyBy('id');

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = 0.0;
        $totalLiabilities = 0.0;
        $totalEquity = 0.0;
        $netProfit = 0.0;

        foreach ($accounts as $account) {
            $bal = $balances[$account->id] ?? null;
            if ($bal === null) {
                continue;
            }
            $amount = $this->sectionBalance($account->type, $bal['debit'], $bal['credit']);

            if (in_array($account->type, ['revenue', 'expense'], true)) {
                // Roll P&L into retained earnings (revenue − expenses).
                $netProfit += $account->type === 'revenue' ? $amount : -$amount;

                continue;
            }
            if (abs($amount) < 0.005) {
                continue;
            }
            $line = ['account_code' => $account->account_code, 'name' => $account->name, 'category' => $account->category, 'amount' => $amount];

            match ($account->type) {
                'asset' => [$assets[] = $line, $totalAssets += $amount],
                'liability' => [$liabilities[] = $line, $totalLiabilities += $amount],
                'equity' => [$equity[] = $line, $totalEquity += $amount],
                default => null,
            };
        }

        $netProfit = round($netProfit, 2);
        $totalEquity = round($totalEquity + $netProfit, 2);

        return [
            'as_at' => $to,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'retained_current_year' => $netProfit,
            'total_assets' => round($totalAssets, 2),
            'total_liabilities' => round($totalLiabilities, 2),
            'total_equity' => $totalEquity,
            'balanced' => abs($totalAssets - ($totalLiabilities + $totalEquity)) < 0.01,
        ];
    }

    /**
     * Ledger enquiry: every posted line on an account in a date range with a
     * running balance. Opening balance is the natural balance before $from.
     */
    public function accountMovements(GlAccount $account, string $from, string $to, int|array|null $branchId = null): array
    {
        $opening = 0.0;
        $prior = $this->totals->sums(null, Carbon::parse($from)->subDay()->toDateString(), $branchId, [$account->id])[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
        $opening = $this->naturalBalance($account, $prior['debit'], $prior['credit']);

        $lines = DB::table('gl_journal_lines as l')
            ->join('gl_journals as j', 'j.id', '=', 'l.journal_id')
            ->whereIn('j.status', ['posted', 'reversed']) // a reversed journal and its reversal cancel out only when both count
            ->where('l.account_id', $account->id)
            ->fromDay('j.journal_date', $from)
            ->untilDay('j.journal_date', $to)
            ->tap(fn ($q) => Companies::within($q, 'j.branch_id', $branchId))
            ->orderByDesc('j.journal_date')->orderByDesc('j.id')->orderByDesc('l.id')->limit(self::MOST_LINES + 1)
            ->get(['j.id as journal_id', 'j.journal_number', 'j.journal_date', 'j.description as jdesc', 'j.reference',
                'j.source_type', 'j.source_id', 'l.description', 'l.debit', 'l.credit']);

        $running = $opening;
        $sign = $account->normal_balance === 'debit' ? 1 : -1;
        // Nobody reads a hundred thousand lines: the last ones, and what the balance was before them.
        if ($more = $lines->count() > self::MOST_LINES) {
            $lines = $lines->take(self::MOST_LINES);
            $all = $this->totals->sums(null, $to, $branchId, [$account->id])[$account->id];
            $running = round($this->naturalBalance($account, $all['debit'], $all['credit']) - $sign * $lines->sum(fn ($l) => (float) $l->debit - (float) $l->credit), 2);
        }
        $before = $running;
        $rows = [];
        foreach ($lines->reverse() as $l) {
            $running = round($running + $sign * ((float) $l->debit - (float) $l->credit), 2);
            $rows[] = [
                'journal_id' => (int) $l->journal_id,
                'journal_number' => $l->journal_number,
                'source_type' => $l->source_type,
                'source_id' => $l->source_id !== null ? (int) $l->source_id : null,
                'date' => Carbon::parse($l->journal_date)->toDateString(),
                'description' => $l->description ?: $l->jdesc,
                'reference' => $l->reference,
                'debit' => (float) $l->debit,
                'credit' => (float) $l->credit,
                'balance' => $running,
            ];
        }

        return [
            'opening' => round($opening, 2),
            'closing' => round($running, 2),
            'before' => $more ? $before : null, // lines were left out: the balance where these begin
            'rows' => $rows,
        ];
    }
}
