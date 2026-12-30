<?php

namespace App\Services\Health;

use App\Fiscal\FiscalState;
use App\Fiscal\Models\FiscalDevice;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\Layby;
use App\Models\OfflineSale;
use App\Models\PlannedPrice;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\TillShift;
use App\Services\StockReconciliation;
use App\Services\Assets;
use App\Services\BookTotals;
use App\Services\Companies;
use App\Services\FinancialYearService;
use App\Services\GlPostingService;
use App\Services\GroupReportService;
use App\Services\LedgerReportService;
use App\Services\OpeningBalanceService;
use App\Services\Safety\AuditChain;
use App\Services\SettingsService;
use App\Services\StockLedgerService;
use App\Services\TillShiftService;
use App\Support\Books;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The System Health runner (operations/system-health.md ★). Runs every
 * integrity invariant the ERP relies on and returns a grouped, at-a-glance
 * verdict. New invariants are added as a method here and listed in checks().
 */
class HealthCheckRunner
{
    public function __construct(
        private readonly GlPostingService $gl,
        private readonly LedgerReportService $ledger,
        private readonly StockLedgerService $stock,
        private readonly OpeningBalanceService $opening,
    ) {}

    /** @return array{groups: array, summary: array} */
    public function run(): array
    {
        $checks = [
            fn () => $this->journalsBalanced(),
            fn () => $this->perCompany($this->trialBalance(...)),
            fn () => $this->dayTotals(),
            fn () => $this->perCompany($this->arControl(...)),
            fn () => $this->perCompany($this->apControl(...)),
            fn () => $this->sistersAgree(),
            fn () => $this->stockValueGl(),
            fn () => $this->cashNotNegative(),
            fn () => $this->laybyMoney(),
            fn () => $this->shiftsAgree(),
            fn () => $this->expensesInTheBooks(),
            fn () => $this->thingsWeOwn(),
            fn () => $this->offlineSales(),
            fn () => $this->fiscal(),
            fn () => $this->perCompany($this->openPeriod(...)),
            fn () => $this->stockIntegrity(),
            fn () => $this->stockDocuments(),
            fn () => $this->negativeStock(),
            fn () => $this->staleDraftPos(),
            fn () => $this->plannedPrices(),
            fn () => $this->recordUntouched(),
        ];

        $results = [];
        foreach ($checks as $check) {
            try {
                $found = $check();
                array_push($results, ...(is_array($found) ? $found : [$found]));
            } catch (\Throwable $e) {
                $results[] = new HealthResult('error', 'System', 'Check failed to run', 'fail', $e->getMessage());
            }
        }

        $groups = [];
        foreach ($results as $r) {
            $groups[$r->group][] = $r->toArray();
        }

        $summary = [
            'ok' => count(array_filter($results, fn ($r) => $r->status === 'ok')),
            'warn' => count(array_filter($results, fn ($r) => $r->status === 'warn')),
            'fail' => count(array_filter($results, fn ($r) => $r->status === 'fail')),
            'overall' => 'ok',
        ];
        $summary['overall'] = $summary['fail'] > 0 ? 'fail' : ($summary['warn'] > 0 ? 'warn' : 'ok');

        return ['groups' => $groups, 'summary' => $summary];
    }

    // ── Financial ────────────────────────────────────────────────────────

    private function journalsBalanced(): HealthResult
    {
        $unbalanced = DB::query()->fromSub(DB::table('gl_journal_lines as l')->join('gl_journals as j', 'j.id', '=', 'l.journal_id')->where('j.status', 'posted')
            ->groupBy('l.journal_id')->havingRaw('ABS(SUM(l.debit) - SUM(l.credit)) > 0.004')->select('l.journal_id'), 'x')->count();
        $total = GlJournal::where('status', 'posted')->count();

        return $unbalanced === 0
            ? new HealthResult('journals_balanced', 'Financial', 'Every posted journal balances', 'ok', "All {$total} journals balanced.")
            : new HealthResult('journals_balanced', 'Financial', 'Every posted journal balances', 'fail', "{$unbalanced} unbalanced journal(s).", link: 'finance.journals.index');
    }

    /**
     * With more than one company each must be right by itself. The checks keep their names: only what is wrong says where.
     *
     * @param  callable(int|array|null, ?int): HealthResult  $check
     */
    private function perCompany(callable $check): HealthResult
    {
        $companies = app(Companies::class);
        if (! $companies->many()) {
            return $check(null, null);
        }
        $last = null;
        foreach ($companies->all() as $company) {
            $last = $check($companies->branches($company->id), $company->id);
            if ($last->status !== 'ok') {
                return new HealthResult($last->key, $last->group, $last->label, $last->status, "{$company->name}: {$last->message}", $last->fix, $last->link);
            }
        }

        return new HealthResult($last->key, $last->group, $last->label, 'ok', "Right for all {$companies->all()->count()} companies.");
    }

    /** What one company says the other owes = what that one says it owes, but for goods still on the way. @return list<HealthResult> */
    private function sistersAgree(): array
    {
        if (! app(Companies::class)->many()) {
            return [];
        }
        $off = app(GroupReportService::class)->for(now()->toDateString(), now()->toDateString())['difference'];

        return [abs($off) < 0.01
            ? new HealthResult('sisters_agree', 'Financial', 'Sister companies agree', 'ok', 'What they owe each other is the same on both sides.')
            : new HealthResult('sisters_agree', 'Financial', 'Sister companies agree', 'warn', sprintf('%.2f apart: one of them wrote down a payment and the other not yet.', $off), link: 'reports.group')];
    }

    private function trialBalance(int|array|null $of = null): HealthResult
    {
        $tb = $this->ledger->trialBalance(now()->toDateString(), $of);

        return $tb['balanced']
            ? new HealthResult('trial_balance', 'Financial', 'Trial balance balanced', 'ok', 'Debits = credits.')
            : new HealthResult('trial_balance', 'Financial', 'Trial balance balanced', 'fail',
                sprintf('Out by %.2f.', abs($tb['total_debit'] - $tb['total_credit'])), link: 'finance.reports.trial-balance');
    }

    /** Reports read totals per day (BookTotals). A wrong one is taken away at once, so the reports are right again. */
    private function dayTotals(): HealthResult
    {
        $totals = app(BookTotals::class);
        if (($wrong = $totals->wrong()) === []) {
            return new HealthResult('day_totals', 'Financial', 'Totals per day = the entries', 'ok', 'Every day agrees.');
        }
        $totals->drop($wrong);
        Log::error('finance.day_totals_wrong', ['days' => array_slice($wrong, 0, 50)]);

        return new HealthResult('day_totals', 'Financial', 'Totals per day = the entries', 'warn', count($wrong).' day(s) had a wrong total, first '.$wrong[0].'. They are taken away and made again tonight; reports are right.');
    }

    private function arControl(int|array|null $of = null): HealthResult
    {
        $sub = round(array_sum(array_diff_key(Customer::balances(null, $of), array_flip(Customer::where('is_walk_in', true)->pluck('id')->all()))), 2);
        $ctrl = round($this->gl->accountBalance(Books::DEBTORS, $of), 2);

        return abs($sub - $ctrl) < 0.01
            ? new HealthResult('ar_control', 'Financial', 'AR sub-ledger = Debtors control (1210)', 'ok', sprintf('Both %.2f.', $ctrl))
            : new HealthResult('ar_control', 'Financial', 'AR sub-ledger = Debtors control (1210)', 'fail',
                sprintf('Sub-ledger %.2f vs control %.2f.', $sub, $ctrl), link: 'finance.receipts.index');
    }

    private function apControl(int|array|null $of = null): HealthResult
    {
        $sub = round(array_sum(Supplier::balances(null, $of)), 2);
        $ctrl = round($this->gl->accountBalance(Books::CREDITORS, $of), 2);

        return abs($sub - $ctrl) < 0.01
            ? new HealthResult('ap_control', 'Financial', 'AP sub-ledger = Creditors control (2110)', 'ok', sprintf('Both %.2f.', $ctrl))
            : new HealthResult('ap_control', 'Financial', 'AP sub-ledger = Creditors control (2110)', 'fail',
                sprintf('Sub-ledger %.2f vs control %.2f.', $sub, $ctrl), link: 'finance.payments.index');
    }

    /** Nothing planned that is late: nothing to say. @return list<HealthResult> */
    private function plannedPrices(): array
    {
        $late = PlannedPrice::whereNull('applied_at')->beforeDay('from_day', now()->subHour()->toDateString())->count()
            + (now()->hour >= 1 ? PlannedPrice::whereNull('applied_at')->onDay('from_day', today()->toDateString())->count() : 0);

        return $late === 0 ? [] : [new HealthResult('planned_prices', 'Hygiene', 'New prices came in on their day', 'warn', "{$late} new prices should have started already. The scheduler is not running.", link: 'sales.price-lists.index')];
    }

    private function stockValueGl(): HealthResult
    {
        $value = round($this->opening->stockValue() + $this->opening->onTheWayValue(), 2); // goods between branches are still ours
        $gl = round($this->gl->accountBalance(Books::STOCK), 2);

        $apart = round(abs($value - $gl), 2);

        return $apart <= $this->opening->rounding()
            ? new HealthResult('stock_gl', 'Financial', 'Stock value = Inventory control (1310)', 'ok', $apart < 0.01 ? sprintf('Both %.2f.', $gl) : sprintf('%.2f, and %.2f from rounding to cents.', $gl, $apart))
            : new HealthResult('stock_gl', 'Financial', 'Stock value = Inventory control (1310)', 'fail',
                sprintf('Stock %.2f vs the books %.2f — likely un-journalised opening stock.', $value, $gl), fix: 'admin.health.post-opening-stock');
    }

    /** A till or petty cash tin cannot hold less than nothing: something was not written down. */
    private function cashNotNegative(): HealthResult
    {
        $below = Branch::where('status', 'active')->get(['id', 'name'])->flatMap(fn (Branch $b) => collect([Books::TILL => 'till', Books::PETTY_CASH => 'petty cash'])
            ->filter(fn ($_, $code) => GlAccount::where('account_code', $code)->exists() && $this->gl->accountBalance((string) $code, $b->id) < -0.004)
            ->map(fn (string $place) => "{$place} at {$b->name}")->values());

        return $below->isEmpty()
            ? new HealthResult('cash_not_negative', 'Financial', 'No till or petty cash below nothing', 'ok', 'All of them hold money or are empty.')
            : new HealthResult('cash_not_negative', 'Financial', 'No till or petty cash below nothing', 'warn', 'Below nothing: '.$below->join(', ').'. Record the money that was put in, or count it.', link: 'finance.today');
    }

    private function laybyMoney(): HealthResult
    {
        $held = round((float) Layby::where('status', 'active')->where('in_books', true)->sum('deposit_paid'), 2);
        $books = GlAccount::where('account_code', Books::LAYBY_DEPOSITS)->exists() ? round($this->gl->accountBalance(Books::LAYBY_DEPOSITS), 2) : 0.0;
        $old = Layby::where('status', 'active')->where('in_books', false)->count();
        if (abs($held - $books) > 0.004) {
            return new HealthResult('layby_gl', 'Financial', 'Lay-by money agrees with the books', 'fail', "Paid on open lay-bys: {$held}. In the books: {$books}.", link: 'sales.laybys.index');
        }

        return $old > 0
            ? new HealthResult('layby_gl', 'Financial', 'Lay-by money agrees with the books', 'warn', "{$old} older lay-by(s) have no goods and their money is not in the books. Open each one and put its goods on it.", link: 'sales.laybys.index')
            : new HealthResult('layby_gl', 'Financial', 'Lay-by money agrees with the books', 'ok', 'What customers paid on lay-bys is in the books.');
    }

    /** What was counted less what should have been there is what the books say was over or short. */
    private function shiftsAgree(): HealthResult
    {
        $wrong = [];
        TillShift::whereNotNull('closed_at')->where('closed_at', '>=', now()->subDays(90))->with('counts', 'user:id,name')->chunkById(200, function ($shifts) use (&$wrong) {
            $should = app(TillShiftService::class)->expectedOf($shifts);
            foreach ($shifts as $s) {
                foreach ($s->counts as $c) {
                    if (abs((float) $c->counted - $should[$s->id][$c->gl_account_id] - (float) $c->over) > 0.004) {
                        $wrong[$s->id] = "{$s->user?->name} ({$s->opened_at->format('j M')})";
                    }
                }
            }
        });

        return $wrong === []
            ? new HealthResult('till_shifts', 'Financial', 'Shifts agree with the books', 'ok', 'Every ended shift of the last 90 days agrees.')
            : new HealthResult('till_shifts', 'Financial', 'Shifts agree with the books', 'fail', 'Look at: '.implode(', ', array_slice($wrong, 0, 5)).'.', link: 'finance.shifts.index');
    }

    private function expensesInTheBooks(): HealthResult
    {
        $wrong = Expense::where('status', '!=', 'cancelled')->where(fn ($q) => $q->whereDoesntHave('journal')
            ->orWhereRaw('ABS(total - (SELECT COALESCE(SUM(credit),0) FROM gl_journal_lines WHERE gl_journal_lines.journal_id = expenses.gl_journal_id)) > 0.004'))->count();
        $alone = GlJournal::where('journal_type', 'expense')->where('source_type', Expense::class)->whereNotIn('source_id', Expense::withTrashed()->select('id'))->count();

        return $wrong + $alone === 0
            ? new HealthResult('expenses_gl', 'Financial', 'Every expense is in the books', 'ok', 'Expenses and journals agree.')
            : new HealthResult('expenses_gl', 'Financial', 'Every expense is in the books', 'fail', "{$wrong} expense(s) and {$alone} journal(s) do not agree.", link: 'finance.expenses.index');
    }

    /** @return list<HealthResult> nothing when nobody keeps the list */
    private function thingsWeOwn(): array
    {
        if (FixedAsset::doesntExist()) {
            return [];
        }
        $same = app(Assets::class)->check();
        $ok = abs($same['list'][0] - $same['books'][0]) < 0.01 && abs($same['list'][1] - $same['books'][1]) < 0.01;

        return [$ok
            ? new HealthResult('assets_gl', 'Financial', 'Things we own agree with the books', 'ok', 'Price and what was written off are the same.')
            : new HealthResult('assets_gl', 'Financial', 'Things we own agree with the books', 'warn', sprintf('Price: list %.2f, books %.2f. Written off: list %.2f, books %.2f.', $same['list'][0], $same['books'][0], $same['list'][1], $same['books'][1]), link: 'finance.assets.index')];
    }

    private function offlineSales(): HealthResult
    {
        $stopped = OfflineSale::where('status', '!=', 'saved')->whereNull('checked_at')->count();

        return $stopped === 0
            ? new HealthResult('offline_sales', 'Financial', 'Every sale made without internet is saved', 'ok', 'Nothing is waiting.')
            : new HealthResult('offline_sales', 'Financial', 'Every sale made without internet is saved', 'fail', "{$stopped} sale(s) could not be saved.", link: 'sales.offline.index');
    }

    /** @return list<HealthResult> nothing for a business without fiscal receipts */
    private function fiscal(): array
    {
        return FiscalDevice::with('branch')->whereNotNull('certificate')->get()->map(function (FiscalDevice $d) {
            ['status' => $status, 'words' => $words] = app(FiscalState::class)->of($d);

            return new HealthResult("fiscal_{$d->id}", 'Financial', "Fiscal receipts of {$d->branch->name}", $status, $words);
        })->all();
    }

    private function openPeriod(int|array|null $of = null, ?int $company = null): HealthResult
    {
        app(FinancialYearService::class)->periodFor(now(), $company);
        try {
            $period = $this->gl->openPeriodFor(now(), $of === null ? null : max((array) $of));

            return new HealthResult('open_period', 'Financial', 'Current period is open', 'ok', "Open: {$period->name}.");
        } catch (\Throwable $e) {
            return new HealthResult('open_period', 'Financial', 'Current period is open', 'fail', $e->getMessage(), link: 'finance.periods.index');
        }
    }

    // ── Stock ────────────────────────────────────────────────────────────

    private function recordUntouched(): HealthResult
    {
        $chain = app(AuditChain::class);
        $said = $chain->result();
        $answer = fn (string $status, string $words) => new HealthResult('audit_chain', 'System', 'Nobody changed "Who changed what"', $status, $words, link: 'admin.audit-log.index');
        if ($said === null) {
            return $answer('warn', 'It is long, so it is checked at night. That has not happened yet.');
        }
        if ($said['wrong']) {
            return $answer('fail', 'Somebody changed the record in the database. '.implode(' ', array_slice($said['wrong'], 0, 3)));
        }

        if ($when = $chain->wasCut()) {
            return $answer('warn', 'On '.substr($when, 0, 16).' the end of the record was missing. That is right only if a backup was put back then.');
        }

        return ($late = $chain->late()) > 0 ? $answer('warn', "{$late} lines are not sealed yet. Is the scheduler running?") : $answer('ok', number_format($said['lines'], 0, '.', ' ').' lines, all as they were written.');
    }

    private function stockIntegrity(): HealthResult
    {
        $mismatches = $this->stock->verifyIntegrity();

        return $mismatches->isEmpty()
            ? new HealthResult('stock_integrity', 'Stock', 'Stock levels = ledger sums', 'ok', 'Every level matches its ledger.')
            : new HealthResult('stock_integrity', 'Stock', 'Stock levels = ledger sums', 'fail',
                "{$mismatches->count()} part/branch level(s) drifted from the ledger.", link: 'inventory.stock.index');
    }

    /** Every movement has its document and every document its movement, and no line of the history is missing. */
    private function stockDocuments(): HealthResult
    {
        $wrong = app(StockReconciliation::class)->problems()->count();

        return $wrong === 0
            ? new HealthResult('stock_documents', 'Stock', 'Stock agrees with the documents', 'ok', 'Sales, jobs, receipts, corrections and moves all match the stock history.')
            : new HealthResult('stock_documents', 'Stock', 'Stock agrees with the documents', 'fail',
                "{$wrong} thing(s) do not agree. Open Stock Reconciliation.", link: 'inventory.reconciliation.index');
    }

    private function negativeStock(): HealthResult
    {
        $negatives = StockLevel::where('qty_on_hand', '<', 0)->count();

        return $negatives === 0
            ? new HealthResult('negative_stock', 'Stock', 'No negative stock', 'ok', 'All levels ≥ 0.')
            : new HealthResult('negative_stock', 'Stock', 'No negative stock', 'warn',
                "{$negatives} level(s) below zero.", link: 'inventory.stock.index');
    }

    // ── Hygiene ──────────────────────────────────────────────────────────

    private function staleDraftPos(): HealthResult
    {
        $days = (int) app(SettingsService::class)->get('purchasing.stale_draft_days');
        $cutoff = now()->subDays($days);
        $stale = PurchaseOrder::where('status', 'draft')->where('created_at', '<', $cutoff)->count();

        return $stale === 0
            ? new HealthResult('stale_draft_pos', 'Hygiene', 'No purchase orders stuck in draft', 'ok', "No order waits longer than {$days} days.")
            : new HealthResult('stale_draft_pos', 'Hygiene', 'No purchase orders stuck in draft', 'warn',
                "{$stale} order(s) not sent for more than {$days} days.", link: 'purchasing.orders.index');
    }
}
