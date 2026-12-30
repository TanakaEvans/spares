<?php

namespace App\Services;

use App\Exceptions\ShiftException;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\GlJournalLine;
use App\Models\TillShift;
use App\Models\TillShiftCount;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One person, one drawer (docs/modules/07-finance-accounts/7.13-cashier-shifts.md).
 * The books write on every cash entry whose shift it is, so what should be in
 * the drawer is added up and never guessed from the clock.
 */
class TillShiftService
{
    public function __construct(private readonly FeatureService $features, private readonly CashPlaces $cash) {}

    public function used(?int $branch): bool
    {
        return $branch !== null && $this->features->enabled('money.shifts', $branch);
    }

    /** The drawers of notes: our own money first, then ZiG and the like. @return Collection<int, GlAccount> */
    public function tills(): Collection
    {
        return collect([$this->cash->till()])->concat($this->cash->foreign()->filter(fn (GlAccount $a) => $this->cash->isTill($a)))->values();
    }

    public function open(?int $user, int $branch): ?TillShift
    {
        return $user === null ? null : TillShift::where('user_id', $user)->where('branch_id', $branch)->whereNull('closed_at')->first();
    }

    /** @throws ShiftException the counter sells nothing without a shift */
    public function mustBeOpen(?int $user, int $branch): void
    {
        if ($this->used($branch) && ! $this->open($user, $branch)) {
            throw new ShiftException('Start your shift first: count the money in the drawer.');
        }
    }

    /**
     * Whose drawer does this entry belong to? Asked by GlPostingService, inside its
     * transaction; the shift is held so nobody ends it at the same moment.
     *
     * @param  list<array<string,mixed>>  $lines
     * @param  bool  $strict  cash that comes in needs a shift
     */
    public function forEntry(?int $branch, ?int $user, array $lines, bool $strict): ?int
    {
        if ($user === null || ! $this->used($branch)) {
            return null;
        }
        $tills = $this->tills()->pluck('id')->all();
        $mine = array_filter($lines, fn ($l) => in_array($l['account_id'], $tills, true));
        if ($mine === []) {
            return null;
        }
        $shift = TillShift::where('user_id', $user)->where('branch_id', $branch)->whereNull('closed_at')->lockForUpdate()->first();
        if (! $shift && $strict && array_sum(array_map(fn ($l) => (float) $l['debit'] - (float) $l['credit'], $mine)) > 0.004) {
            throw new ShiftException('To take cash you need a shift. Start it under Cashier shifts.');
        }

        return $shift?->id;
    }

    /** A sale made without internet belongs to the shift of that moment, also when it was ended since. */
    public function at(?int $user, int $branch, CarbonInterface $moment): ?TillShift
    {
        if ($user === null || ! $this->used($branch)) {
            return null;
        }
        $of = fn () => TillShift::where('user_id', $user)->where('branch_id', $branch);

        return $of()->where('opened_at', '<=', $moment)->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', $moment))->latest('opened_at')->first()
            ?? $this->open($user, $branch);
    }

    /** @param  array<int, mixed>  $counted  till account => how much is in the drawer */
    public function start(User $by, int $branch, array $counted): TillShift
    {
        return DB::transaction(function () use ($by, $branch, $counted) {
            User::whereKey($by->id)->lockForUpdate()->first(); // two presses at once start one shift
            if ($this->open($by->id, $branch)) {
                throw new ShiftException('Your shift is already open.');
            }
            $shift = TillShift::create(['branch_id' => $branch, 'user_id' => $by->id, 'opened_at' => now()]);
            foreach ($this->tills() as $till) {
                $shift->counts()->create(['gl_account_id' => $till->id, 'opened' => round((float) ($counted[$till->id] ?? 0), 2)]);
            }

            return $shift;
        });
    }

    public function drop(TillShift $shift, GlAccount $till, float $amount, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($shift, $till, $amount, $by, $note) {
            $shift = $this->hold($shift);
            if ($shift->closed_at) {
                throw new ShiftException('This shift is already ended.', 'amount');
            }
            if (round($amount, 2) <= 0) {
                throw new ShiftException('Enter how much money it is.', 'amount');
            }
            // The words give nothing away: the cashier may not know what should be there.
            if ($amount > ($this->expected($shift)[$till->id] ?? 0) + 0.004) {
                throw new ShiftException('That is more than there can be in the drawer. Count it again.', 'amount');
            }
            $shift->drops()->create(['gl_account_id' => $till->id, 'amount' => round($amount, 2), 'note' => $note, 'created_by' => $by->id]);
        });
    }

    /** @param  array<int, mixed>  $counted */
    public function end(TillShift $shift, array $counted, ?float $left, User $by, ?string $note = null): TillShift
    {
        return DB::transaction(function () use ($shift, $counted, $left, $by, $note) {
            $shift = $this->hold($shift);
            if ($shift->closed_at) {
                throw new ShiftException('This shift is already ended.');
            }
            $own = $this->cash->till()->id;
            if ($left !== null && $left > round((float) ($counted[$own] ?? 0), 2) + 0.004) {
                throw new ShiftException('More cannot stay in the drawer than you counted.', 'left');
            }
            // A kind of money that was added since the shift began.
            foreach ($this->tills() as $till) {
                $shift->counts()->firstOrCreate(['gl_account_id' => $till->id]);
            }
            foreach ($shift->counts()->get() as $row) {
                $row->update(['counted' => round((float) ($counted[$row->gl_account_id] ?? 0), 2)]);
            }
            $shift->update(['closed_at' => now(), 'closed_by' => $by->id, 'left_in_drawer' => $left, 'note' => $note]);

            return $this->settle($shift, $by, $note);
        });
    }

    /** The count was written down wrong. @param array<int, mixed> $counted */
    public function correct(TillShift $shift, array $counted, User $by, string $why): TillShift
    {
        return DB::transaction(function () use ($shift, $counted, $by, $why) {
            $shift = $this->hold($shift);
            if (! $shift->closed_at) {
                throw new ShiftException('This shift is still open. End it first.');
            }
            $before = $shift->counts()->pluck('counted', 'gl_account_id')->all();
            foreach ($shift->counts()->get() as $row) {
                if (isset($counted[$row->gl_account_id])) {
                    $row->update(['counted' => round((float) $counted[$row->gl_account_id], 2)]);
                }
            }
            app(AuditLogService::class)->record('money.shift_corrected', $shift, before: $before, after: $shift->counts()->pluck('counted', 'gl_account_id')->all(), note: $why, userId: $by->id, branchId: $shift->branch_id);

            return $this->settle($shift, $by, $why);
        });
    }

    /** Make the books say what was counted: post only what is not posted yet. */
    public function settle(TillShift $shift, User $by, ?string $note = null): TillShift
    {
        return DB::transaction(function () use ($shift, $by, $note) {
            $shift = $this->hold($shift);
            if (! $shift->closed_at) {
                return $shift;
            }
            $expected = $this->expected($shift);
            $short = 0.0; // of all kinds of money together, in our own
            foreach ($shift->counts()->with('account')->get() as $row) {
                $should = $expected[$row->gl_account_id];
                $over = round((float) $row->counted - $should, 2);
                $new = round($over - (float) $row->over, 2);
                if ($new != 0.0) {
                    $movement = $row->account->currency
                        ? app(ForeignMoneyService::class)->difference($row->account, $shift, $new, $by, $note, $should, (float) $row->counted)
                        : app(CashMovementService::class)->difference($row->account, $shift, $new, $by, $note, $should, (float) $row->counted);
                    $short += $new < 0 ? (float) $movement->amount : -(float) $movement->amount;
                }
                $row->update(['expected' => $should, 'over' => $over]);
            }
            app(ExceptionAlerts::class)->shiftShort($shift, round($short, 2));

            return $shift->load('counts');
        });
    }

    /**
     * What should be in the drawer now, per kind of money, in its own currency.
     *
     * @return array<int, float>
     */
    public function expected(TillShift $shift): array
    {
        return $this->expectedOf(collect([$shift]))[$shift->id];
    }

    /** @param Collection<int, TillShift> $shifts @return array<int, array<int, float>> shift => till => amount */
    public function expectedOf(Collection $shifts): array
    {
        $ids = $shifts->pluck('id');
        $tills = $this->tills();
        $foreign = $tills->filter->currency->pluck('id')->all();
        $out = $shifts->mapWithKeys(fn ($s) => [$s->id => $tills->mapWithKeys(fn ($t) => [$t->id => 0.0])->all()])->all();
        foreach (TillShiftCount::whereIn('till_shift_id', $ids)->get() as $row) {
            $out[$row->till_shift_id][$row->gl_account_id] = (float) $row->opened;
        }
        $lines = GlJournalLine::query()->join('gl_journals as j', 'j.id', '=', 'gl_journal_lines.journal_id')->whereIn('j.till_shift_id', $ids)->where('j.status', '!=', 'void')->whereIn('gl_journal_lines.account_id', $tills->pluck('id'))
            ->groupBy('j.till_shift_id', 'gl_journal_lines.account_id')->selectRaw('j.till_shift_id as shift, gl_journal_lines.account_id as till, SUM(debit) - SUM(credit) as own, SUM(amount_fc) as fc')->get();
        foreach ($lines as $l) {
            $out[$l->shift][$l->till] = ($out[$l->shift][$l->till] ?? 0) + (float) (in_array((int) $l->till, $foreign, true) ? $l->fc : $l->own);
        }
        foreach (DB::table('till_drops')->whereIn('till_shift_id', $ids)->groupBy('till_shift_id', 'gl_account_id')->selectRaw('till_shift_id as shift, gl_account_id as till, SUM(amount) as amount')->get() as $d) {
            $out[$d->shift][$d->till] = ($out[$d->shift][$d->till] ?? 0) - (float) $d->amount;
        }

        return array_map(fn ($row) => array_map(fn ($v) => round($v, 2), $row), $out);
    }

    /** Our own money in the drawers of open shifts of a branch; the rest of the till is in the safe. */
    public function inDrawers(int $branch): float
    {
        $own = $this->cash->till()->id;

        return round(array_sum(array_map(fn ($r) => $r[$own], $this->expectedOf(TillShift::where('branch_id', $branch)->whereNull('closed_at')->get()))), 2);
    }

    /** What the last one left in a drawer here, for the person who starts now. */
    public function lastLeft(int $branch): ?float
    {
        $last = TillShift::where('branch_id', $branch)->whereNotNull('closed_at')->latest('closed_at')->latest('id')->value('left_in_drawer');

        return $last === null ? null : (float) $last;
    }

    /** What a form needs to count the drawer. @return list<array{id:int,label:string,symbol:?string}> */
    public function toCount(): array
    {
        $symbols = Currency::pluck('symbol', 'code');

        return $this->tills()->map(fn (GlAccount $t) => ['id' => $t->id, 'label' => $t->currency ? $t->plain() : 'Money in the drawer', 'symbol' => $t->currency ? $symbols[$t->currency] ?? $t->currency : null])->all();
    }

    private function hold(TillShift $shift): TillShift
    {
        return TillShift::lockForUpdate()->findOrFail($shift->id);
    }
}
