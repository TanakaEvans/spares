<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\GlAccount;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\User;
use App\Support\Books;
use App\Support\Days;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The owner's first screen: every branch side by side, worked out from the ledger and the documents. */
class OwnerOverviewService
{
    public const PERIODS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month'];

    public function __construct(
        private readonly ReportService $reports,
        private readonly LedgerReportService $ledger,
        private readonly BranchContext $branches,
        private readonly ApprovalList $approvals,
        private readonly HomeService $home,
    ) {}

    public function for(User $user, string $period): array
    {
        [$from, $to, $before, $beforeEnd] = $this->dates($period);
        // Always every branch this person has, whichever one is chosen at the top.
        $mine = $this->branches->reachable();
        $shown = Branch::where('status', 'active')->when($mine !== null, fn ($q) => $q->whereIn('id', $mine))->orderByDesc('is_main_branch')->orderBy('name')->get();
        $open = $this->owing();
        $late = $open->where('late', true);
        $low = $this->lowStock();

        $rows = $shown->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name] + $this->figures($b->id, $from, $to, $before, $beforeEnd) + [
            'late' => round($late->where('branch_id', $b->id)->sum('owing'), 2),
            'low_stock' => $low[$b->id] ?? 0,
            'people_in' => User::active()->where('is_support', false)->onDay('last_login_at', today())->whereHas('branches', fn ($q) => $q->where('branches.id', $b->id)->where('is_home', true))->count(),
            'people' => User::active()->where('is_support', false)->whereHas('branches', fn ($q) => $q->where('branches.id', $b->id)->where('is_home', true))->count(),
        ])->values();

        // For the whole business the total is asked from the books, so closed branches count too.
        $total = $mine !== null ? collect(['sales', 'sales_before', 'profit', 'money_in', 'owed', 'late', 'low_stock'])->mapWithKeys(fn ($k) => [$k => round((float) $rows->sum($k), 2)])->all()
            : $this->figures(null, $from, $to, $before, $beforeEnd) + ['late' => round($late->sum('owing'), 2), 'low_stock' => array_sum($low)];

        return ['period' => $period, 'periods' => self::PERIODS, 'total' => $total, 'branches' => $rows, 'needs' => $this->needs($user, $open), 'approvals' => $this->approvals->waitingFor($user)];
    }

    /** @return array{sales:float,sales_before:float,profit:float,money_in:float,owed:float} */
    public function figures(int|array|null $branch, string $from, string $to, string $before, string $beforeEnd): array
    {
        $books = $this->ledger->incomeStatement($from, $to, $branch);
        $cost = (float) collect($books['expenses'])->where('category', 'cogs')->sum('amount');

        return [
            'sales' => $this->reports->netSales($from, $to, $branch),
            'sales_before' => $this->reports->netSales($before, $beforeEnd, $branch),
            'profit' => round($books['total_revenue'] - $cost, 2),
            'money_in' => $this->moneyIn($from, $to, $branch),
            'owed' => $this->owed($branch),
        ];
    }

    /** Cash, card and transfers taken, less cash given back. */
    private function moneyIn(string $from, string $to, int|array|null $branch): float
    {
        $docs = fn () => DB::table('sales_documents as d')->where('d.status', 'posted')->fromDay('d.document_date', $from)->untilDay('d.document_date', $to)->when($branch, fn ($q) => $q->whereIn('d.branch_id', (array) $branch));
        $sales = (float) $docs()->join('sales_payments as p', 'p.document_id', '=', 'd.id')->where('d.document_type', 'invoice')->whereNotIn('p.method', ['account', SpecialOrderService::PAID_BEFORE])->sum('p.amount')
            + SpecialOrderService::depositsTaken($from, $to, $branch);
        $back = (float) $docs()->where('d.document_type', 'credit_note')->where('d.credit_mode', 'refund_cash')->sum('d.total_incl');
        $debts = (float) DB::table('customer_receipts')->fromDay('receipt_date', $from)->untilDay('receipt_date', $to)->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->sum('amount');

        return round($sales + $debts - $back, 2);
    }

    private function owed(int|array|null $branch): float
    {
        $account = GlAccount::where('account_code', Books::DEBTORS)->value('id');
        $row = $this->ledger->balancesByAccount(null, now()->toDateString(), $branch)[$account] ?? null;

        return $row ? round($row['debit'] - $row['credit'], 2) : 0.0;
    }

    /** Invoices on account that are not paid up, with the branch that sold them. */
    private function owing(): Collection
    {
        $today = Days::number(today()->toDateString());

        return OpenInvoices::query()->join('customers as c', 'c.id', '=', 'd.customer_id')
            ->get(['d.branch_id', 'd.customer_id', 'd.document_date', 'c.payment_terms_days', DB::raw('o.charge - o.paid as owing')])
            ->each(function ($r) use ($today) {
                $r->late = Days::number($r->document_date) + (int) $r->payment_terms_days < $today;
            });
    }

    /** @return array<int, int> by branch */
    private function lowStock(): array
    {
        return StockLevel::where('reorder_point', '>', 0)->whereRaw('(qty_on_hand - qty_reserved) <= reorder_point')->groupBy('branch_id')->selectRaw('branch_id, COUNT(*) as n')->toBase()->pluck('n', 'branch_id')->map(intval(...))->all();
    }

    /** @return list<array{label:string,count:int,url:string}> */
    private function needs(User $user, Collection $open): array
    {
        $all = $this->branches->mayTogether($user) ? ['branch_id' => 'all'] : []; // the lists open on what was counted here
        $list = collect($this->home->waiting($user))->where('count', '>', 0)
            ->map(fn ($w) => ['label' => $w['label'], 'count' => $w['count'], 'url' => route($w['route'], ($w['params'] ?? []) + $all)]);
        $overdue = PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])->beforeDay('expected_date', today())->count();
        if ($overdue && $user->mayUse('purchasing.orders.index')) {
            $list->push(['label' => 'supplier orders that are late', 'count' => $overdue, 'url' => route('purchasing.orders.index', $all)]);
        }
        if ($user->mayUse('reports.customers.index')) {
            // Open invoices can only overstate a balance, so few customers need the exact sum.
            $sums = $open->groupBy('customer_id')->map->sum('owing');
            $near = Customer::whereIntegerInRaw('id', $sums->keys())->where('credit_limit', '>', 0)->pluck('credit_limit', 'id')->filter(fn ($limit, $id) => $sums[$id] > $limit);
            $balances = $near->isEmpty() ? [] : Customer::balances($near->keys()->all());
            $over = $near->filter(fn ($limit, $id) => ($balances[$id] ?? 0) > $limit)->count();
            if ($over > 0) {
                $list->push(['label' => 'customers above their credit limit', 'count' => $over, 'url' => route('reports.customers.index')]);
            }
        }

        if ($user->mayUse('my-business.alerts.index') && app(FeatureService::class)->enabled('business.alerts') && ($n = Alert::seen()->whereNull('seen_at')->when(! $user->mayUse('see.cost'), fn ($q) => $q->whereNotIn('kind', ExceptionAlerts::ABOUT_COST))->count())) {
            $list->prepend(['label' => 'alerts to look at', 'count' => $n, 'url' => route('my-business.alerts.index', $all)]);
        }

        return $list->values()->all();
    }

    /** @return array{0:string,1:string,2:string,3:string} from, to, and the same days one period earlier */
    private function dates(string $period): array
    {
        $to = today();
        $from = match ($period) {
            'week' => today()->startOfWeek(),
            'month' => today()->startOfMonth(),
            default => today(),
        };
        [$before, $end] = match ($period) {
            'week' => [$from->copy()->subWeek(), $to->copy()->subWeek()],
            'month' => [$from->copy()->subMonthNoOverflow(), $to->copy()->subMonthNoOverflow()],
            default => [today()->subWeek(), today()->subWeek()], // the same weekday
        };

        return [$from->toDateString(), $to->toDateString(), $before->toDateString(), $end->toDateString()];
    }
}
