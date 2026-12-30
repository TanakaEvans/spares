<?php

namespace App\Services;

use App\Mail\DocumentMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** What the Money centre does by itself for one shop: promises and warnings once a day, and the day in short by email. */
class MoneyDayWork
{
    public function __construct(
        private readonly PromiseService $promises,
        private readonly MoneyTodayService $today,
        private readonly OwedToUsService $owed,
        private readonly CashPlaces $cash,
        private readonly NotificationRouterService $tell,
        private readonly SettingsService $settings,
        private readonly CurrencyService $currency,
        private readonly DocumentIdentityService $identity,
        private readonly Assets $assets,
        private readonly StandingEntries $standing,
        private readonly ForeignMoneyService $foreign,
    ) {}

    /** @return array{broken:int,due:int} */
    public function morning(): array
    {
        $this->foreign->monthEnd();
        $this->assets->writeOff();
        $this->standing->work();
        $broken = $this->promises->refresh();
        foreach ($broken as $p) {
            $this->tell->fire('money.promise_broken', ['title' => "{$p->customer->name} did not pay as promised", 'message' => $this->money((float) $p->amount).' was promised for '.$p->promised_for->format('j F').'.', 'url' => route('finance.owed-to-us.index')], $p->branch_id);
        }
        $due = $this->today->repeatingDue()->filter(fn ($b) => $b->next_due->isSameDay(today()->addDays((int) $this->settings->get('money.bill_reminder_days'))));
        foreach ($due as $bill) {
            $this->tell->fire('money.bill_due', ['title' => "{$bill->name} is due on ".$bill->next_due->format('j F'), 'message' => 'Usually '.$this->money((float) $bill->usual_amount).'.', 'url' => route('finance.expenses.create', ['repeating' => $bill->id])], $bill->branch_id);
        }
        foreach ($this->today->fullTills() as $till) {
            $this->tell->fire('money.till_high', ['title' => "Bank the takings at {$till['branch']}", 'message' => 'The till has '.$this->money($till['amount']).'.', 'url' => route('finance.takings.index', ['branch_id' => $till['id']])], $till['id']);
        }
        $this->runningLow();
        $over = $this->owed->rows()->where('over_limit', true)->pluck('name', 'customer_id');
        $before = collect(Cache::get('money.over_limit', []));
        foreach ($over->diffKeys($before) as $name) { // told once, not every day
            $this->tell->fire('money.customer_over_limit', ['title' => "{$name} owes more than their limit", 'message' => 'They cannot buy more on account until they pay.', 'url' => route('finance.owed-to-us.index', ['show' => 'over'])]);
        }
        Cache::forever('money.over_limit', $over->all());

        return ['broken' => $broken->count(), 'due' => $due->count()];
    }

    /** Parts that came under their lowest quantity since the last time; each is told once, until it is bought again. */
    private function runningLow(): void
    {
        $low = DB::table('stock_levels')->where('reorder_point', '>', 0)->whereRaw('(qty_on_hand - qty_reserved) <= reorder_point')->get(['id', 'branch_id']);
        $told = array_flip(Cache::get('stock.told_low', []));
        foreach ($low->reject(fn ($l) => isset($told[$l->id]))->groupBy('branch_id') as $branch => $new) {
            $n = $new->count();
            $this->tell->fire('inventory.stock_below_reorder', ['title' => $n === 1 ? 'One more part is running low' : "{$n} more parts are running low",
                'message' => 'See What to order.', 'url' => route('inventory.reorder.index', ['branch_id' => $branch])], (int) $branch);
        }
        Cache::forever('stock.told_low', $low->pluck('id')->all());
    }

    /** Sends the day in short once, when its time has come. */
    public function summary(): bool
    {
        $to = trim((string) $this->settings->get('money.daily_summary_to'));
        $at = today()->setTimeFromTimeString((string) $this->settings->get('money.daily_summary_time'));
        if ($to === '' || now()->lt($at) || ! Cache::add('money.summary.'.today()->toDateString(), true, now()->addDays(2))) {
            return false;
        }
        $day = today()->toDateString();
        $flow = $this->today->flow($day, $day);
        $sales = app(ReportService::class)->netSales($day, $day);
        $owed = $this->owed->rows();
        $promised = DB::table('payment_promises')->where('status', 'open')->onDay('promised_for', today()->addDay())->count();
        $text = implode("\n", [
            'Sales today: '.$this->money($sales), 'Money in: '.$this->money($flow['in']), 'Money out: '.$this->money($flow['out']), '',
            'In the tills now: '.$this->money($this->cash->inTill(null)), 'Owed to us: '.$this->money($owed->sum('total')).', of which late: '.$this->money($owed->sum('late')),
            "Promised for tomorrow: {$promised} ".($promised === 1 ? 'customer' : 'customers'),
        ]);
        Mail::to($to)->queue(new DocumentMail('Your day in short, '.today()->format('j F'), 'Your day in short', $text, $this->identity->for()));

        return true;
    }

    private function money(float $amount): string
    {
        return $this->currency->say($amount);
    }
}
