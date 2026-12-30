<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\TillShift;
use App\Models\User;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Money in another currency after the sale: its worth when the rate changes,
 * counting it, taking it to the bank and changing it. In the books it is always
 * worth today's selling rate; what a new rate makes it gain or lose goes to
 * "exchange profit or loss".
 */
class ForeignMoneyService
{
    public function __construct(private readonly GlPostingService $gl, private readonly CashPlaces $cash, private readonly CurrencyService $currency) {}

    /** After a new rate: what we hold is worth more or less than before. Safe to run again. @return float profit (+) or loss (-) */
    public function revalue(Currency|string $currency, ?int $userId = null, ?\DateTimeInterface $on = null): float
    {
        $code = $currency instanceof Currency ? $currency->code : $currency;

        return DB::transaction(function () use ($code, $userId, $on) {
            $on = $on ? Carbon::parse($on) : now();
            $to = $on->isToday() ? null : $on->toDateString();
            $rate = $this->currency->rateFor($code, $on);
            $sum = 0.0;
            foreach ($this->cash->foreign()->where('currency', $code) as $account) {
                foreach (Branch::orderBy('id')->pluck('id') as $branch) {
                    $sum += $difference = round($this->gl->foreignBalance($account, $branch, $to) / $rate - $this->gl->accountBalance($account, $branch, $to), 2);
                    if ($difference == 0.0) {
                        continue;
                    }
                    $side = fn (float $n) => ['debit' => max(0, $n), 'credit' => max(0, -$n)];
                    $this->gl->post('cash', $on, "{$account->plain()}: rate of the day {$rate}", [['account' => $account] + $side($difference), ['account' => Books::EXCHANGE] + $side(-$difference)],
                        branch: $branch, userId: $userId, fromSubLedger: true);
                }
            }

            return round($sum, 2);
        });
    }

    /** On the first days of a month: the value on the last day of the month before, while that month is still open. */
    public function monthEnd(): void
    {
        $end = today()->startOfMonth()->subDay();
        foreach ($this->cash->foreign()->pluck('currency')->unique() as $code) {
            if (! Cache::add("money.month_end.{$code}.{$end->format('Y-m')}", true, now()->addDays(40))) {
                continue;
            }
            try {
                $this->revalue($code, on: $end);
                $this->revalue($code); // the rate may have moved since
            } catch (DomainException $e) {
                Log::info('finance.month_end_rate_skipped', ['currency' => $code, 'why' => $e->getMessage()]);
            }
        }
    }

    /** Somebody counted the notes of one currency. */
    public function count(GlAccount $till, int $branch, float $counted, User $by, ?string $note = null): CashMovement
    {
        return DB::transaction(function () use ($till, $branch, $counted, $by, $note) {
            GlAccount::whereKey($till->id)->lockForUpdate()->first();
            $expected = $this->gl->foreignBalance($till, $branch);
            $over = round($counted - $expected, 2);
            $short = GlAccount::where('account_code', Books::TILL_DIFFERENCE)->firstOrFail();

            return $this->save('till_count', $branch, $over < 0 ? $till : $short, $over < 0 ? $short : $till, abs($over), $this->worth(abs($over), $till), $by, null, $note, $expected, $counted);
        });
    }

    /** What a cashier had too much (or, below nothing, too little) at the end of a shift. */
    public function difference(GlAccount $till, TillShift $shift, float $over, User $by, ?string $note, float $expected, float $counted): CashMovement
    {
        $short = GlAccount::where('account_code', Books::TILL_DIFFERENCE)->firstOrFail();
        $movement = $this->save('till_count', $shift->branch_id, $over < 0 ? $till : $short, $over < 0 ? $short : $till, abs($over), $this->worth(abs($over), $till), $by, null, $note, $expected, $counted);
        $movement->update(['till_shift_id' => $shift->id]);

        return $movement;
    }

    /**
     * Take it to the bank, or change it for other money. `$got`: how much came
     * in at the other side, when that is another currency.
     */
    public function move(GlAccount $from, GlAccount $to, int $branch, float $amount, ?float $got, User $by, ?string $slip = null): CashMovement
    {
        $same = $from->currency === $to->currency;
        [$amount, $got] = [round($amount, 2), round($same ? $amount : (float) $got, 2)];
        if ($from->id === $to->id) {
            throw new ExpenseRefusedException('Choose where the money goes.', 'to_id');
        }
        if ($amount <= 0) {
            throw new ExpenseRefusedException('Enter how much money it is.', 'amount');
        }
        if ($got <= 0) {
            throw new ExpenseRefusedException('Enter how much you got for it.', 'got');
        }

        return DB::transaction(function () use ($from, $to, $branch, $amount, $got, $same, $by, $slip) {
            $this->cash->assertEnough($from, $branch, $amount);

            return $this->save($same ? 'bank_takings' : 'exchange', $branch, $from, $to, $amount, $this->worth($amount, $from), $by, $slip, null, got: $got);
        });
    }

    private function worth(float $amount, GlAccount $account): float
    {
        return $account->currency ? round($amount / $this->currency->rateFor($account->currency), 2) : $amount;
    }

    private function save(string $type, int $branch, GlAccount $from, GlAccount $to, float $fc, float $value, User $by, ?string $reference, ?string $note, ?float $expected = null, ?float $counted = null, ?float $got = null): CashMovement
    {
        $foreign = $from->currency ? $from : $to;
        $movement = CashMovement::create(['type' => $type, 'branch_id' => $branch, 'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $value, 'currency' => $foreign->currency,
            'amount_fc' => $from->currency ? $fc : ($got ?? $fc), 'expected' => $expected, 'counted' => $counted, 'reference' => $reference, 'note' => $note, 'created_by' => $by->id]);
        $in = $got === null ? $value : $this->worth($got, $to);
        $profit = round($in - $value, 2);
        $lines = [['account' => $to, 'debit' => $in, 'fc' => $got ?? $fc], ['account' => $from, 'credit' => $value, 'fc' => $fc]];
        if ($profit != 0.0) {
            $lines[] = ['account' => Books::EXCHANGE, 'debit' => max(0, -$profit), 'credit' => max(0, $profit)];
        }
        $lines = array_values(array_filter($lines, fn ($l) => ($l['debit'] ?? 0) > 0 || ($l['credit'] ?? 0) > 0));
        if (count($lines) > 1) {
            $journal = $this->gl->post('cash', now(), CashMovementService::TYPES[$type], $lines, $reference, CashMovement::class, $movement->id, $branch, $by->id, true);
            $movement->update(['gl_journal_id' => $journal->id]);
        }

        return $movement;
    }
}
