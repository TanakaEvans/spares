<?php

namespace App\Services;

use App\Exceptions\PaymentRefusedException;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\GlAccount;
use App\Models\PayWay;
use App\Support\Books;
use Illuminate\Support\Facades\DB;

/**
 * Ways to pay (docs/product/14, Phase 21). Cash, card and EFT in the currency of
 * the books are always there; the shop adds others, such as EcoCash or cash in
 * ZiG. A price stays in the currency of the books; a customer who pays in
 * another one pays it at the selling rate of the day.
 */
class PayWayService
{
    /** How each older method is called by a tax office that asks. */
    private const FISCAL = ['cash' => 'Cash', 'card' => 'Card', 'eft' => 'BankTransfer', 'account' => 'Credit'];

    public function __construct(private readonly CurrencyService $currency, private readonly SettingsService $settings, private readonly CountryService $country) {}

    /** Validation of one payment row, for every screen that takes payment. */
    public static function rules(string $at = 'payments.*.'): array
    {
        return ["{$at}method" => ['required', 'in:cash,card,eft,account'], "{$at}amount" => ['required', 'numeric', 'gt:0'], "{$at}tendered" => ['nullable', 'numeric', 'min:0'],
            "{$at}reference" => ['nullable', 'string', 'max:100'], "{$at}way" => ['nullable', 'integer'], "{$at}amount_fc" => ['nullable', 'numeric', 'gt:0'], "{$at}change_in_base" => ['nullable', 'boolean']];
    }

    /** What a payment window needs; null when there is nothing beside the plain three. */
    public function forScreen(?int $branch): ?array
    {
        $ways = PayWay::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $step = $this->step($branch);
        if ($ways->isEmpty() && $step <= 0.01) {
            return null;
        }
        $symbols = Currency::whereIn('code', $ways->pluck('currency'))->pluck('symbol', 'code');
        $rates = $ways->pluck('currency')->unique()->mapWithKeys(fn (string $code) => [$code => $this->rateState($code, $branch)]);
        $second = $this->settings->get('currency.dual_display', $branch) ? $rates->first(fn ($r) => $r['rate'] !== null && ! $r['base']) : null;

        return [
            'ways' => $ways->map(fn (PayWay $w) => ['id' => $w->id, 'name' => $w->name, 'method' => $w->method, 'currency' => $w->currency, 'symbol' => $symbols[$w->currency] ?? $w->currency,
                'needs_reference' => $w->needs_reference, 'foreign' => ! $rates[$w->currency]['base']] + $rates[$w->currency])->values()->all(),
            'step' => $step,
            'second' => $second ? ['symbol' => $symbols[$second['code']] ?? $second['code'], 'rate' => $second['rate']] : null,
        ];
    }

    /** @return array{code:string, base:bool, rate:?float, date:?string, old:bool, blocked:?string} */
    public function rateState(string $code, ?int $branch): array
    {
        $currency = Currency::where('code', $code)->firstOrFail();
        if ($currency->is_base) {
            return ['code' => $code, 'base' => true, 'rate' => 1.0, 'date' => null, 'old' => false, 'blocked' => null];
        }
        $last = ExchangeRate::where('currency_id', $currency->id)->untilDay('rate_date', today())->orderByDesc('rate_date')->first();
        $old = $last === null || ! $last->rate_date->isToday();
        $blocked = $last === null ? "Enter the rate of {$currency->symbol} first." : ($old && $this->settings->get('currency.block_sales_without_daily_rate', $branch) ? "Enter today's rate of {$currency->symbol} first." : null);

        return ['code' => $code, 'base' => false, 'rate' => $last ? (float) $last->sell_rate : null, 'date' => $last?->rate_date->toDateString(), 'old' => $old, 'blocked' => $blocked];
    }

    /** A price in the second currency for a slip, at the rate of that day; null when the shop does not show it. */
    public function second(float $amount, ?int $branch, $date): ?string
    {
        $code = $this->settings->get('currency.dual_display', $branch) ? PayWay::where('is_active', true)->whereNotIn('currency', Currency::where('is_base', true)->select('code'))->orderBy('sort_order')->orderBy('id')->value('currency') : null;
        $currency = $code ? Currency::where('code', $code)->first() : null;
        $rate = $currency ? (float) ExchangeRate::where('currency_id', $currency->id)->untilDay('rate_date', $date)->orderByDesc('rate_date')->value('sell_rate') : 0.0;

        return $rate > 0 ? $this->currency->say(round($amount * $rate, 2), $currency->symbol).' at '.rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.') : null;
    }

    /** Currencies the shop takes money in that have no rate of today. @return list<string> symbols */
    public function withoutTodaysRate(): array
    {
        return PayWay::where('is_active', true)->distinct()->pluck('currency')->map(fn (string $c) => $this->rateState($c, null))
            ->filter(fn (array $r) => $r['old'])->map(fn (array $r) => Currency::where('code', $r['code'])->value('symbol'))->values()->all();
    }

    /**
     * Check what the screen sent and add what the books need to each row.
     * `amount` stays the part of the price it pays, in the currency of the books.
     *
     * @param  list<array>  $payments
     * @param  bool  $asIs  a slip of the offline till: nothing may be rounded any more
     * @return list<array>
     */
    public function read(array $payments, int $branch, bool $asIs = false): array
    {
        $step = $asIs ? 0.01 : $this->step($branch);

        return array_map(function (array $p) use ($branch, $step) {
            $way = empty($p['way']) ? null : (PayWay::with('account')->where('is_active', true)->find($p['way']) ?? throw new PaymentRefusedException('This way to pay is no longer used. Choose another one.'));
            $amount = round((float) $p['amount'], 2);
            $tendered = isset($p['tendered']) ? round((float) $p['tendered'], 2) : null;
            $row = ['method' => $way?->method ?? $p['method'], 'amount' => $amount, 'reference' => $p['reference'] ?? null, 'pay_way_id' => $way?->id, 'currency' => null, 'exchange_rate' => 1,
                'amount_fc' => null, 'change_in_base' => false, 'rounding' => 0.0, 'account' => $way?->account];
            if ($way?->needs_reference && trim((string) $row['reference']) === '') {
                throw new PaymentRefusedException("Type the reference number of the {$way->name} payment.");
            }
            $rate = 1.0;
            $pays = $amount; // in the currency the customer pays in
            if ($way && $way->account->currency) {
                $state = $this->rateState($way->currency, $branch);
                if ($state['blocked']) {
                    throw new PaymentRefusedException($state['blocked']);
                }
                $rate = $state['rate'];
                $pays = round((float) ($p['amount_fc'] ?? $amount * $rate), 2);
                if (abs($pays - $amount * $rate) > 0.005 * max(1, $rate) + 0.0051) {
                    throw new PaymentRefusedException('The rate of the day has changed. Close this window, open it again and tell the customer the new amount.');
                }
                $row = ['currency' => $way->currency, 'exchange_rate' => $rate] + $row;
            }
            if ($row['method'] === 'cash' && $step > 0.01) {
                $whole = round(round($pays / $step) * $step, 2);
                $row['rounding'] = round(($whole - $pays) / $rate, 2);
                $pays = $whole;
            }
            if ($row['currency']) {
                $row['amount_fc'] = $pays;
            }
            $change = $tendered === null ? 0.0 : max(0, round($tendered - $pays, 2));
            if ($tendered !== null && $row['currency'] && $tendered < $pays - 0.004) {
                throw new PaymentRefusedException('The customer gave less than the amount.');
            }
            if ($change > 0 && $row['currency'] && ($p['change_in_base'] ?? false)) {
                $row['change_in_base'] = true;
                $change = round(round($change / $rate / $step) * $step, 2);
            }

            return $row + ['tendered' => $tendered, 'change_given' => $change];
        }, array_values($payments));
    }

    /** The columns of a saved payment. */
    public function columns(array $row): array
    {
        return array_diff_key($row, ['account' => 1]);
    }

    /** The one foreign currency everything was paid in; otherwise the document is in the currency of the books. */
    public function documentCurrency(array $rows): array
    {
        $used = array_unique(array_map(fn ($r) => $r['currency'] ?? '', $rows));

        return count($used) === 1 && $used[0] !== '' ? ['currency' => $used[0], 'exchange_rate' => $rows[0]['exchange_rate']] : [];
    }

    /**
     * Where the money of a sale goes in the books (not what is on account).
     *
     * @return list<array>
     */
    public function ledger(array $rows, string $cashWords, string $bankWords): array
    {
        $till = $bank = $rounding = 0.0;
        $lines = [];
        foreach ($rows as $r) {
            if (! in_array($r['method'], ['cash', 'card', 'eft'], true)) {
                continue;
            }
            $rounding += $r['rounding'];
            if ($r['account'] === null) {
                $r['method'] === 'cash' ? $till += $r['amount'] + $r['rounding'] : $bank += $r['amount'];

                continue;
            }
            $in = ['account' => $r['account'], 'debit' => round($r['amount'] + $r['rounding'], 2), 'credit' => 0, 'description' => $r['method'] === 'cash' ? $cashWords : $bankWords, 'fc' => $r['amount_fc']];
            if ($r['change_in_base']) { // all the notes stay; the change comes out of the other till
                $in = ['debit' => round($in['debit'] + $r['change_given'], 2), 'fc' => $r['tendered']] + $in;
                $till -= $r['change_given'];
            }
            $lines[] = $in;
        }
        $line = fn (string $account, float $n, string $words) => ['account' => $account, 'debit' => max(0, round($n, 2)), 'credit' => max(0, round(-$n, 2)), 'description' => $words];
        if (round($till, 2) != 0.0) {
            $lines[] = $line(Books::TILL, $till, $till > 0 ? $cashWords : 'Change given');
        }
        if (round($bank, 2) > 0) {
            $lines[] = $line(Books::BANK, $bank, $bankWords);
        }
        if (round($rounding, 2) != 0.0) {
            $lines[] = $line(Books::TILL_DIFFERENCE, -$rounding, 'Cash rounded');
        }

        return $lines;
    }

    /** What a tax office calls this payment. */
    public function fiscalType(?PayWay $way, string $method): string
    {
        return $way?->fiscal_type ?? self::FISCAL[$method] ?? 'Other';
    }

    /** The till that holds cash of this currency. */
    public function tillFor(string $currency): ?GlAccount
    {
        return PayWay::where('method', 'cash')->where('currency', $currency)->with('account')->first()?->account;
    }

    /** The shop's list with what its country offers beside it. @return list<array> */
    public function list(): array
    {
        $have = PayWay::with('account')->orderBy('sort_order')->orderBy('id')->get();
        $offers = collect($this->country->fact('pay_ways', []))->reject(fn (array $o) => $have->contains('code', $o['code']));

        return [...$have->map(fn (PayWay $w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'method' => $w->method, 'currency' => $w->currency, 'on' => $w->is_active, 'needs_reference' => $w->needs_reference])->all(),
            ...$offers->map(fn (array $o) => ['id' => null, 'code' => $o['code'], 'name' => $o['name'], 'method' => $o['method'], 'currency' => $o['currency'], 'on' => false, 'needs_reference' => $o['reference'] ?? false])->values()->all()];
    }

    /** What a new shop in this country starts with. */
    public function startWith(): void
    {
        foreach ($this->country->fact('pay_ways', []) as $offer) {
            if ($offer['on']) {
                $this->switchOn($offer['code']);
            }
        }
    }

    public function switchOn(string $code): PayWay
    {
        if ($way = PayWay::where('code', $code)->first()) {
            $way->update(['is_active' => true]);

            return $way;
        }
        $offer = collect($this->country->fact('pay_ways', []))->firstWhere('code', $code) ?? throw new PaymentRefusedException('This way to pay is not known.');

        return $this->add($offer['name'], $offer['method'], $offer['currency'], $offer['reference'] ?? false, $offer['fiscal'] ?? null, $code);
    }

    /** Change what the till calls a way to pay; the code behind it never changes so past documents keep meaning. */
    public function rename(PayWay $way, string $name): PayWay
    {
        $name = trim($name);
        if ($name === '') {
            throw new PaymentRefusedException('Give this way a name.');
        }
        if (PayWay::where('name', $name)->where('id', '!=', $way->id)->exists()) {
            throw new PaymentRefusedException("Another way is already called {$name}.");
        }
        $way->update(['name' => $name]);

        return $way;
    }

    /**
     * Swap a way's sort_order with its active neighbour in $direction (up|down).
     * Inactive and country-offered rows are skipped so the visible order moves cleanly.
     */
    public function move(PayWay $way, string $direction): void
    {
        $siblings = PayWay::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $i = $siblings->search(fn (PayWay $w) => $w->id === $way->id);
        if ($i === false) {
            throw new PaymentRefusedException('Switch it on before moving it.');
        }
        $swap = $direction === 'up' ? $siblings->get($i - 1) : $siblings->get($i + 1);
        if (! $swap) {
            return; // already at the edge
        }
        DB::transaction(function () use ($way, $swap) {
            [$a, $b] = [(int) $way->sort_order, (int) $swap->sort_order];
            // Equal sort_order values on new rows (every add uses 100+count) are pulled apart first.
            if ($a === $b) {
                $swap->update(['sort_order' => $b + 1]);
                $b = (int) $swap->fresh()->sort_order;
            }
            $way->update(['sort_order' => $b]);
            $swap->update(['sort_order' => $a]);
        });
    }

    public function add(string $name, string $method, string $currency, bool $needsReference = false, ?string $fiscal = null, ?string $code = null): PayWay
    {
        return DB::transaction(function () use ($name, $method, $currency, $needsReference, $fiscal, $code) {
            $money = Currency::where('code', $currency)->firstOrFail();
            if ($money->is_base && $method === 'cash') {
                throw new PaymentRefusedException("Cash in {$money->symbol} is always there.");
            }
            if ($method === 'cash' && PayWay::where('method', 'cash')->where('currency', $currency)->exists()) {
                throw new PaymentRefusedException("There is already a way to take cash in {$money->symbol}.");
            }
            $money->update(['is_active' => true]);

            return PayWay::create(['code' => $code ?? 'own_'.((int) PayWay::max('id') + 1), 'name' => $name, 'method' => $method, 'currency' => $currency, 'needs_reference' => $needsReference,
                'fiscal_type' => $fiscal ?? self::FISCAL[$method], 'gl_account_id' => $this->account($name, $method, $money)->id, 'is_active' => true, 'sort_order' => 100 + PayWay::count()]);
        });
    }

    /** Its own place in the books, so each kind of money can be counted. */
    private function account(string $name, string $method, Currency $currency): GlAccount
    {
        [$first, $last] = $method === 'cash' ? Books::MORE_TILLS : ($method === 'card' ? Books::MORE_BANKS : Books::WALLETS);
        $used = GlAccount::whereIn('account_code', array_map(strval(...), range($first, $last)))->lockForUpdate()->pluck('account_code')->all();
        $code = collect(range($first, $last))->map(strval(...))->first(fn (string $c) => ! in_array($c, $used, true)) ?? throw new PaymentRefusedException('There is no room for more ways to pay.');

        return GlAccount::create(['account_code' => $code, 'name' => $name, 'plain_name' => $method === 'cash' ? "Till {$currency->symbol}" : $name, 'type' => 'asset', 'category' => 'current_asset', 'is_control_account' => false,
            'normal_balance' => 'debit', 'is_active' => true, 'show_in_expenses' => false, 'default_vat' => false,
            // A journal by hand could not say how many ZiG it is.
            'allow_direct_posting' => $currency->is_base, 'currency' => $currency->is_base ? null : $currency->code]);
    }

    private function step(?int $branch): float
    {
        return max(0.01, (float) $this->settings->get('currency.cash_rounding_step', $branch));
    }
}
