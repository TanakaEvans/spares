<?php

namespace App\Services;

use App\Exceptions\InsufficientCashException;
use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\PayWay;
use App\Support\Books;
use Illuminate\Support\Collection;

/**
 * Where the money is. Till and petty cash belong to a branch and cannot go
 * below nothing; the bank belongs to the whole business.
 */
class CashPlaces
{
    public const TILL = Books::TILL;

    public const PETTY = Books::PETTY_CASH;

    private const BANKS = [Books::BANK, Books::SAVINGS];

    public function __construct(private readonly GlPostingService $gl) {}

    public function till(): GlAccount
    {
        return GlAccount::where('account_code', self::TILL)->firstOrFail();
    }

    public function petty(): GlAccount
    {
        return GlAccount::where('account_code', self::PETTY)->firstOrFail();
    }

    /** Money that is not in the currency of the books. @return Collection<int, GlAccount> */
    public function foreign(): Collection
    {
        return GlAccount::where('is_active', true)->whereNotNull('currency')->orderBy('account_code')->get();
    }

    public function isTill(GlAccount $account): bool
    {
        return $account->account_code === self::TILL || in_array((int) $account->account_code, range(...Books::MORE_TILLS), true);
    }

    /**
     * @return list<array{id:int, label:string, currency:string, symbol:string, till:bool, amount:float, worth:float}>
     */
    public function inForeign(int|array|null $branch): array
    {
        $symbols = Currency::pluck('symbol', 'code');

        return $this->foreign()->map(function (GlAccount $a) use ($branch, $symbols) {
            $of = $this->isTill($a) ? $branch : app(Companies::class)->around($branch); // a bank account belongs to the whole company

            return ['id' => $a->id, 'label' => $a->plain(), 'currency' => $a->currency, 'symbol' => $symbols[$a->currency] ?? $a->currency, 'till' => $this->isTill($a),
                'amount' => $this->gl->foreignBalance($a, $of), 'worth' => round($this->gl->accountBalance($a, $of), 2)];
        })->values()->all();
    }

    /** The bank accounts to choose from: those of the company where we work now. */
    public function banksHere(): Collection
    {
        return $this->banks(app(Companies::class)->idsAround(app(BranchContext::class)->current()->id));
    }

    /**
     * @param  list<int>|null  $companies  leave out what is named as the account of another company; null: all
     * @return Collection<int, GlAccount> with `label`: what the shop calls it
     */
    public function banks(?array $companies = null): Collection
    {
        $all = BankAccount::where('is_active', true)->whereNotNull('gl_account_id')->get();
        $mine = $companies === null ? $all : $all->filter(fn (BankAccount $a) => in_array($a->company_id ?? app(Companies::class)->first()->id, $companies));
        $others = $all->pluck('gl_account_id')->diff($mine->pluck('gl_account_id'));
        $named = $mine->groupBy('gl_account_id');

        return GlAccount::where('is_active', true)->where('type', 'asset')->whereNull('currency')->whereNotIn('account_code', [self::TILL, self::PETTY])
            ->whereNotIn('id', $others)->where(fn ($q) => $q->whereIn('account_code', self::BANKS)->orWhereIn('id', $named->keys())->orWhereIn('id', PayWay::where('method', '!=', 'cash')->select('gl_account_id')))->orderBy('account_code')->get()
            ->each(fn (GlAccount $a) => $a->setAttribute('label', $named->get($a->id)?->pluck('name')->join(', ') ?: $a->plain()));
    }

    /** @return list<int> every account that is money in hand */
    public function ids(): array
    {
        return [...GlAccount::whereIn('account_code', [self::TILL, self::PETTY])->pluck('id')->all(), ...$this->banks()->pluck('id')->all()];
    }

    public function inTill(int|array|null $branch): float
    {
        return $this->balance(self::TILL, $branch);
    }

    public function inPetty(int|array|null $branch): float
    {
        return $this->balance(self::PETTY, $branch);
    }

    /** Looking never fails: an account that is not there holds nothing. */
    private function balance(string $code, int|array|null $branch): float
    {
        $account = GlAccount::where('account_code', $code)->first();

        return $account ? round($this->gl->accountBalance($account, $branch), 2) : 0.0;
    }

    /** @return list<array{id:int,label:string,balance:float}> */
    public function inBanks(int|array|null $branch = null): array
    {
        $companies = app(Companies::class);
        $of = $companies->around($branch);

        return $this->banks($companies->idsAround($branch))->map(fn (GlAccount $a) => ['id' => $a->id, 'label' => $a->label, 'balance' => round($this->gl->accountBalance($a, $of), 2)])->all();
    }

    /**
     * Call inside a transaction: the account is held until it ends, so two people
     * cannot both spend the last hundred.
     *
     * @throws InsufficientCashException
     */
    public function assertEnough(GlAccount $account, int $branch, float $amount): void
    {
        GlAccount::whereKey($account->id)->lockForUpdate()->first();
        if ($account->currency) { // `amount` is in its own currency
            if ($this->isTill($account) && $amount > ($there = $this->gl->foreignBalance($account, $branch)) + 0.004) {
                throw new InsufficientCashException($account->plain(), $amount, $there, Currency::where('code', $account->currency)->value('symbol'));
            }

            return;
        }
        if (! in_array($account->account_code, [self::TILL, self::PETTY], true)) {
            return; // a bank account may be overdrawn; the bank decides that
        }
        $there = round($this->gl->accountBalance($account, $branch), 2);
        if ($amount > $there + 0.004) {
            throw new InsufficientCashException($account->plain(), $amount, $there);
        }
    }
}
