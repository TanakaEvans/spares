<?php

namespace App\Services;

use App\Exceptions\ExpenseRefusedException;
use App\Models\CashMovement;
use App\Models\GlAccount;
use App\Models\TillShift;
use App\Models\User;
use App\Support\Books;
use Illuminate\Support\Facades\DB;

/** Money moving between till, petty cash, bank and owner (docs/product/04 §4.6). */
class CashMovementService
{
    /** type => words for the lists */
    public const TYPES = [
        'bank_takings' => 'Takings to the bank', 'petty_topup' => 'Petty cash topped up',
        'petty_count' => 'Petty cash counted', 'till_count' => 'Till counted',
        'owner_out' => 'Owner took money out', 'owner_repaid' => 'Owner paid back', 'owner_in' => 'Owner put money in',
        'opening' => 'Money we already had', 'exchange' => 'Money changed', 'between' => 'Moved between our accounts',
    ];

    public function __construct(private readonly GlPostingService $gl, private readonly CashPlaces $cash) {}

    public function bankTakings(int $branch, float $amount, int $bankId, User $by, ?string $slip = null, ?string $on = null): CashMovement
    {
        return $this->move('bank_takings', $branch, $this->cash->till(), $this->bank($bankId), $amount, $by, $slip, null, $on);
    }

    /** From one account of ours to another, seen on the statement of the bank. */
    public function between(int $branch, int $fromId, int $toId, float $amount, User $by, ?string $note = null, ?string $on = null): CashMovement
    {
        return $this->move('between', $branch, $this->place($fromId, $toId), $this->place($toId, $fromId), $amount, $by, null, $note, $on);
    }

    public function topUpPetty(int $branch, float $amount, int $fromId, User $by, ?string $note = null): CashMovement
    {
        $petty = $this->cash->petty();

        return $this->move('petty_topup', $branch, $this->place($fromId, $petty->id), $petty, $amount, $by, null, $note);
    }

    /** @param  string  $type  owner_out | owner_repaid | owner_in | opening */
    public function owner(string $type, int $branch, float $amount, int $placeId, User $by, ?string $note = null, ?string $on = null): CashMovement
    {
        $place = $this->place($placeId);
        $other = GlAccount::where('account_code', match ($type) {
            'owner_out' => Books::OWNER_TAKEN, 'owner_repaid', 'owner_in' => Books::OWNER_LOAN, 'opening' => Books::OPENING,
        })->firstOrFail();
        if ($type === 'owner_repaid' && $amount > ($owed = round($this->gl->accountBalance($other), 2)) + 0.004) {
            throw new ExpenseRefusedException('The business owes the owner only '.app(CurrencyService::class)->say(max(0, $owed)).'.', 'amount');
        }

        return in_array($type, ['owner_out', 'owner_repaid'], true)
            ? $this->move($type, $branch, $place, $other, $amount, $by, null, $note, $on)
            : $this->move($type, $branch, $other, $place, $amount, $by, null, $note, $on);
    }

    /** Somebody counted the notes. A difference goes to "till over or short" so the books match the drawer again. */
    public function count(string $place, int $branch, float $counted, User $by, ?string $note = null): CashMovement
    {
        $account = $place === 'till' ? $this->cash->till() : $this->cash->petty();

        return DB::transaction(function () use ($place, $branch, $counted, $by, $note, $account) {
            GlAccount::whereKey($account->id)->lockForUpdate()->first();
            $expected = round($this->gl->accountBalance($account, $branch), 2);
            $over = round($counted - $expected, 2);
            $overShort = GlAccount::where('account_code', Books::TILL_DIFFERENCE)->firstOrFail();

            $count = $this->save("{$place}_count", $branch, $over < 0 ? $account : $overShort, $over < 0 ? $overShort : $account, abs($over), $by, null, $note, $expected, $counted);
            app(ExceptionAlerts::class)->countShort($count->id, $place, $branch, -$over, $by->id);

            return $count;
        });
    }

    /** What a cashier had too much (or, below nothing, too little) at the end of a shift. */
    public function difference(GlAccount $till, TillShift $shift, float $over, User $by, ?string $note, float $expected, float $counted): CashMovement
    {
        $short = GlAccount::where('account_code', Books::TILL_DIFFERENCE)->firstOrFail();
        $movement = $this->save('till_count', $shift->branch_id, $over < 0 ? $till : $short, $over < 0 ? $short : $till, abs($over), $by, null, $note, $expected, $counted);
        $movement->update(['till_shift_id' => $shift->id]);

        return $movement;
    }

    public function cancel(CashMovement $movement, User $by): CashMovement
    {
        return DB::transaction(function () use ($movement, $by) {
            $movement = CashMovement::lockForUpdate()->findOrFail($movement->id);
            if ($movement->cancelled_at) {
                return $movement;
            }
            if ($movement->till_shift_id) {
                throw new ExpenseRefusedException('This belongs to the shift of a cashier. Correct the count of that shift.', 'amount');
            }
            if ($movement->to) {
                $in = $movement->to->currency ? $movement->journal?->lines->firstWhere('account_id', $movement->to_account_id)?->amount_fc : $movement->journal?->lines->firstWhere('account_id', $movement->to_account_id)?->debit;
                $this->cash->assertEnough($movement->to, $movement->branch_id, (float) $in);
            }
            if ($movement->journal) {
                $this->gl->reverse($movement->journal, self::TYPES[$movement->type].' cancelled', $by->id);
            }
            $movement->update(['cancelled_by' => $by->id, 'cancelled_at' => now()]);

            return $movement;
        });
    }

    private function move(string $type, int $branch, GlAccount $from, GlAccount $to, float $amount, User $by, ?string $reference = null, ?string $note = null, ?string $on = null): CashMovement
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new ExpenseRefusedException('Enter how much money it is.', 'amount');
        }

        return DB::transaction(function () use ($type, $branch, $from, $to, $amount, $by, $reference, $note, $on) {
            if ($from->type === 'asset') {
                $this->cash->assertEnough($from, $branch, $amount);
            }

            return $this->save($type, $branch, $from, $to, $amount, $by, $reference, $note, on: $on);
        });
    }

    private function save(string $type, int $branch, GlAccount $from, GlAccount $to, float $amount, User $by, ?string $reference, ?string $note, ?float $expected = null, ?float $counted = null, ?string $on = null): CashMovement
    {
        $movement = CashMovement::create(['type' => $type, 'branch_id' => $branch, 'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $amount,
            'expected' => $expected, 'counted' => $counted, 'reference' => $reference, 'note' => $note, 'created_by' => $by->id]);
        if ($amount > 0) {
            $journal = $this->gl->post('cash', $on ?? now(), self::TYPES[$type], [['account' => $to, 'debit' => $amount], ['account' => $from, 'credit' => $amount]],
                $reference, CashMovement::class, $movement->id, $branch, $by->id);
            $movement->update(['gl_journal_id' => $journal->id]);
        }

        return $movement;
    }

    private function bank(int $id): GlAccount
    {
        return $this->cash->banksHere()->firstWhere('id', $id) ?? throw new ExpenseRefusedException('Choose the bank account.', 'bank_id');
    }

    /** Till, petty cash or a bank account, never anything else in the books. */
    private function place(int $id, ?int $not = null): GlAccount
    {
        return $id !== $not && in_array($id, $this->cash->ids(), true) ? GlAccount::findOrFail($id) : throw new ExpenseRefusedException('Choose where the money is.', 'place_id');
    }
}
