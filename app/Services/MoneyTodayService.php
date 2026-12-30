<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\PaymentPromise;
use App\Models\RepeatingBill;
use App\Models\User;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The owner's five questions about money (docs/product/04 §4.2), worked out from the books each time. */
class MoneyTodayService
{
    public function __construct(
        private readonly CashPlaces $cash,
        private readonly OwedToUsService $owed,
        private readonly WeOweService $owe,
        private readonly CashForecastService $forecast,
        private readonly SettingsService $settings,
        private readonly BranchContext $branches,
    ) {}

    public function for(User $user, int|array|null $branch): array
    {
        $owed = $this->owed->rows($branch);
        $owe = $this->owe->rows($branch);
        $flow = $this->flow(today()->startOfMonth()->toDateString(), today()->toDateString(), $branch);

        return [
            'have' => $this->have($user, $branch),
            'owed' => ['total' => round($owed->sum('total'), 2), 'late' => round($owed->sum('late'), 2), 'people' => $owed->count()],
            'owe' => ['total' => round($owe->sum('total'), 2), 'soon' => round($owe->sum('soon'), 2), 'late' => round($owe->sum('late'), 2), 'people' => $owe->count()],
            'month' => $flow,
            'forecast' => $this->branches->mayTogether($user) ? $this->forecast->next30($branch) : null,
            'do_today' => $this->doToday($user, $branch, $owe),
        ];
    }

    /** @return array{have:float,owed:float,late:float,owe:float} the one line on Home */
    public function short(User $user, int|array|null $branch): array
    {
        $owed = $this->owed->rows($branch);

        return ['have' => $this->have($user, $branch)['total'], 'owed' => round($owed->sum('total'), 2), 'late' => round($owed->sum('late'), 2), 'owe' => round($this->owe->rows($branch)->sum('total'), 2)];
    }

    /** @return array{till:float,petty:float,banks:?list<array>,total:float} banks only for those who see the whole business */
    public function have(User $user, int|array|null $branch): array
    {
        $till = $this->cash->inTill($branch);
        $petty = $this->cash->inPetty($branch);
        $banks = $this->branches->mayTogether($user) ? $this->cash->inBanks($branch) : null;

        return ['till' => $till, 'petty' => $petty, 'banks' => $banks, 'total' => round($till + $petty + collect($banks)->sum('balance'), 2)];
    }

    /**
     * Money that really came in and went out of till, petty cash and bank. Moving it between them is
     * neither, and a cancelled entry and its reversal are left out together.
     *
     * @return array{in:float,out:float,weeks:list<array>,went:list<array>}
     */
    public function flow(string $from, string $to, int|array|null $branch = null): array
    {
        $places = $this->cash->ids();
        // One line per entry: what it did to our money. Moved between places, or there before we started: not counted.
        $marks = implode(',', array_fill(0, max(1, count($places)), '?'));
        $entries = DB::table('gl_journals as j')->join('gl_journal_lines as l', 'l.journal_id', '=', 'j.id')->join('gl_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.status', 'posted')->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $to)
            ->tap(fn ($q) => Companies::within($q, 'j.branch_id', $branch))
            ->whereNotExists(fn ($q) => $q->from('gl_journals as r')->whereColumn('r.reversing_journal_id', 'j.id'))
            ->groupBy('j.id', 'j.journal_date')
            ->selectRaw("j.id, j.journal_date, SUM(CASE WHEN l.account_id IN ({$marks}) THEN l.debit - l.credit ELSE 0 END) as net, MAX(CASE WHEN a.account_code = ? THEN 1 ELSE 0 END) as opening", [...($places ?: [0]), Books::OPENING]);
        $moved = fn (string $sign) => DB::query()->fromSub(clone $entries, 'e')->where('e.opening', 0)->whereRaw("e.net {$sign}");

        $in = $out = 0.0;
        $weeks = $went = [];
        $add = function (string $day, string $way, float $amount) use (&$weeks, $from) {
            $week = Carbon::parse($day)->startOfWeek()->max(Carbon::parse($from))->toDateString();
            $weeks[$week] ??= ['label' => Carbon::parse($week)->format('j M'), 'in' => 0.0, 'out' => 0.0];
            $weeks[$week][$way] = round($weeks[$week][$way] + $amount, 2);
        };
        foreach ($moved('> 0.004')->groupBy('e.journal_date')->selectRaw('e.journal_date as day, SUM(e.net) as n')->get() as $day) {
            $in += (float) $day->n;
            $add($day->day, 'in', (float) $day->n);
        }
        // Of money that went out, the largest other part of the entry says what it was for.
        $others = DB::table('gl_journal_lines as l')->joinSub($moved('< -0.004')->select('e.id', 'e.journal_date', 'e.net'), 'e', 'e.id', '=', 'l.journal_id')->join('gl_accounts as a', 'a.id', '=', 'l.account_id')
            ->orderBy('l.id')->get(['e.id', 'e.journal_date', 'e.net', 'l.account_id', 'l.debit', 'a.account_code', 'a.plain_name', 'a.name']);
        foreach ($others->groupBy('id') as $journal) {
            $net = round((float) $journal->first()->net, 2);
            $out -= $net;
            $add($journal->first()->journal_date, 'out', -$net);
            $for = $journal->whereNotIn('account_id', $places)->sortByDesc(fn ($l) => (float) $l->debit)->first();
            $key = $for->account_code;
            $went[$key] ??= ['account_id' => $for->account_id, 'label' => $key === Books::CREDITORS ? 'Suppliers paid' : ($for->plain_name ?: $for->name), 'amount' => 0.0];
            $went[$key]['amount'] = round($went[$key]['amount'] - $net, 2);
        }
        ksort($weeks);

        return ['in' => round($in, 2), 'out' => round($out, 2), 'weeks' => array_values($weeks), 'went' => collect($went)->sortByDesc('amount')->values()->all()];
    }

    /** @return list<array{text:string,url:string,button:string}> */
    public function doToday(User $user, int|array|null $branch, ?Collection $owe = null): array
    {
        $owe ??= $this->owe->rows($branch);
        $list = [];
        $add = function (string $permission, string $text, string $url, string $button) use (&$list, $user) {
            if ($user->mayUse($permission)) {
                $list[] = ['text' => $text, 'url' => $url, 'button' => $button];
            }
        };
        $promised = $this->promisedToday($branch);
        if ($promised > 0) {
            $add('finance.owed-to-us.index', $promised === 1 ? 'One customer promised to pay today.' : "{$promised} customers promised to pay today.", route('finance.owed-to-us.index', ['show' => 'promised']), 'See who');
        }
        foreach ($this->repeatingDue($branch) as $bill) {
            $days = (int) today()->diffInDays($bill->next_due, false);
            $when = $days < 0 ? 'was due '.($days === -1 ? 'yesterday' : -$days.' days ago') : ['is due today', 'is due tomorrow'][$days] ?? "is due in {$days} days";
            $add('finance.expenses.create', "{$bill->name} {$when}.", route('finance.expenses.create', ['repeating' => $bill->id]), 'Record it');
        }
        if ($late = $owe->where('late', '>', 0)->count()) {
            $add('finance.we-owe.index', $late === 1 ? 'We are late paying one supplier.' : "We are late paying {$late} suppliers.", route('finance.we-owe.index'), 'See whom');
        }
        foreach ($this->fullTills($branch) as $till) {
            $add('finance.takings.index', "The till at {$till['branch']} has ".app(CurrencyService::class)->say($till['amount']).'. Bank the takings.', route('finance.takings.index', ['branch_id' => $till['id']]), 'Bank it');
        }
        if ((int) $this->settings->get('money.statement_day') === today()->day) {
            $add('finance.statements.run', 'It is the day to send statements.', route('finance.owed-to-us.index'), 'Send them');
        }

        return $list;
    }

    public function promisedToday(int|array|null $branch = null): int
    {
        return PaymentPromise::where('status', 'open')->untilDay('promised_for', today())->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->count();
    }

    /** @return Collection<int, RepeatingBill> */
    public function repeatingDue(int|array|null $branch = null): Collection
    {
        return RepeatingBill::where('is_active', true)->untilDay('next_due', today()->addDays((int) $this->settings->get('money.bill_reminder_days')))
            ->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->orderBy('next_due')->get();
    }

    /** @return list<array{id:int,branch:string,amount:float}> tills with more in them than the shop wants */
    public function fullTills(int|array|null $branch = null): array
    {
        return DB::table('branches')->where('status', 'active')->when($branch, fn ($q) => $q->whereIn('id', (array) $branch))->get(['id', 'name'])
            ->map(fn ($b) => ['id' => $b->id, 'branch' => $b->name, 'amount' => $this->cash->inTill($b->id)])
            ->filter(fn ($b) => ($limit = (float) $this->settings->get('money.till_bank_when_over', $b['id'])) > 0 && $b['amount'] > $limit)->values()->all();
    }

    /**
     * Every kind of expense: this month, the month before and the same month a year ago. The totals
     * are those of the profit and loss.
     *
     * @return array{rows:list<array>,totals:array}
     */
    public function kinds(Carbon $month, int|array|null $branch = null): array
    {
        $ledger = app(LedgerReportService::class);
        $sum = fn (Carbon $m) => $ledger->balancesByAccount($m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString(), $branch);
        [$now, $before, $year] = [$sum($month), $sum($month->copy()->subMonthNoOverflow()), $sum($month->copy()->subYearNoOverflow())];
        $of = fn (array $books, int $id) => round(($books[$id]['debit'] ?? 0) - ($books[$id]['credit'] ?? 0), 2);
        $slips = Expense::where('status', '!=', 'cancelled')->fromDay('expense_date', $month->copy()->startOfMonth())->untilDay('expense_date', $month->copy()->endOfMonth())
            ->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->selectRaw('gl_account_id, COUNT(*) as n')->groupBy('gl_account_id')->pluck('n', 'gl_account_id');
        $rows = GlAccount::where('type', 'expense')->where('category', 'operating')->orderBy('account_code')->get()
            ->map(fn (GlAccount $a) => ['id' => $a->id, 'label' => $a->plain(), 'month' => $of($now, $a->id), 'before' => $of($before, $a->id), 'year' => $of($year, $a->id), 'slips' => (int) ($slips[$a->id] ?? 0)])
            ->filter(fn ($r) => $r['month'] != 0 || $r['before'] != 0 || $r['year'] != 0)->sortByDesc('month')->values();

        return ['rows' => $rows->all(), 'totals' => collect(['month', 'before', 'year'])->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all()];
    }
}
