<?php

namespace App\Services;

use App\Exceptions\UnpricedPartException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PriceRule;
use App\Models\StockLevel;
use App\Models\SupplierPriceList;
use Illuminate\Support\Collection;

/**
 * Price resolution (Module 2.6): customer's list → group's list →
 * list of the branch → default retail → the first price rule that fits → cost-plus. Prices are stored VAT-exclusive.
 *
 * When a part has no entry on any applicable price list, the selling price is
 * derived automatically from its purchase cost: cost × (1 + markup%), with the
 * markup and the whole behaviour driven by settings (`sales.default_markup_pct`,
 * `sales.auto_price_from_cost`). VAT is added on top by computeLine() as usual,
 * so a 40% markup on cost 100 sells at 140 excl / 161 incl at 15% VAT. An
 * explicit price list entry always wins, so individual parts can be overridden.
 */
class PricingService
{
    public function __construct(private readonly SettingsService $settings, private readonly PartTax $tax, private readonly CountryService $country, private readonly PriceRuleService $rules, private readonly Specials $specials) {}

    /**
     * The selling price (VAT-exclusive) for a part. Branch is used to pick the
     * right average cost for the cost-plus fallback; omit it to use the best
     * known cost across branches.
     */
    public function priceFor(Part|int $part, Customer|int|null $customer = null, ?int $branchId = null): float
    {
        $resolved = $this->resolve($part, $customer, $branchId);
        if ($resolved['price'] === null) {
            throw new UnpricedPartException($resolved['part_number']);
        }

        return $resolved['price'];
    }

    /**
     * Resolve a price and say where it came from, without throwing — the till
     * uses this to label an auto-priced line and show the cost it is based on.
     *
     * `source`: list, rule, auto, special or none. With a special: `was` is the price without it. `min_markup`: the lowest a price rule allows for this part, whatever its price comes from.
     *
     * @return array{price: float|null, source: string, cost: float, markup: float, part_number: string, rule: ?PriceRule, min_markup: ?float, list_id: ?int}
     */
    public function resolve(Part|int $part, Customer|int|null $customer = null, ?int $branchId = null, bool $withSpecials = true): array
    {
        $answer = $this->normally($part, $customer, $branchId);
        if (! $withSpecials || ($specials = $this->specials->today())->isEmpty()) {
            return $answer;
        }
        $part = $part instanceof Part ? $part : Part::find($part);
        // The special is taken off what everybody pays, not off a price that is already this customer's own.
        $everybody = $customer ? $this->normally($part, null, $branchId)['price'] : $answer['price'];

        return $this->special($answer, $everybody, $specials, $part, $this->rules->parents(), $branchId);
    }

    private function special(array $answer, ?float $everybody, Collection $specials, ?Part $part, array $parents, ?int $branchId): array
    {
        $best = $everybody === null ? null : $this->specials->best($specials, $part, $everybody, $answer['cost'], $this->rateFor($part?->id), $parents, $branchId, $answer['min_markup']);
        if (! $best || $best['price'] >= $answer['price']) {
            return $answer;
        }

        return ['price' => $best['price'], 'source' => 'special', 'special' => $best['name'], 'was' => $answer['price']] + $answer;
    }

    private function normally(Part|int|null $part, Customer|int|null $customer, ?int $branchId): array
    {
        $partId = $part instanceof Part ? $part->id : (int) $part;
        $part = $part instanceof Part ? $part : Part::find($partId);
        $customer = is_int($customer) ? Customer::find($customer) : $customer;
        $cost = $this->costFor($partId, $branchId);
        $byCost = $this->fromCost($part, $cost, $customer, $branchId);
        $answer = ['cost' => $cost, 'markup' => $byCost['markup'], 'part_number' => $part?->part_number ?? (string) $partId, 'rule' => $byCost['rule'], 'min_markup' => $byCost['min_markup'], 'list_id' => null];

        $lists = [];
        if ($customer) {
            $list = $customer->effectivePriceList();
            if ($list) {
                $lists[] = $list->id;
            }
        }
        if (($own = $this->listOfBranch($branchId)) && ! in_array($own, $lists, true)) {
            $lists[] = $own;
        }
        $default = PriceList::where('is_default', true)->first();
        if ($default && ! in_array($default->id, $lists, true)) {
            $lists[] = $default->id;
        }

        foreach ($lists as $listId) {
            $price = PriceListItem::where('price_list_id', $listId)
                ->where('part_id', $partId)
                ->value('price');
            if ($price !== null) {
                return ['price' => (float) $price, 'source' => 'list', 'list_id' => $listId] + $answer;
            }
        }

        return ['price' => $byCost['price'], 'source' => $byCost['source']] + $answer;
    }

    /** Head office can give a branch its own list (1.13). */
    private function listOfBranch(?int $branch): ?int
    {
        $list = $branch ? Branch::whereKey($branch)->value('price_list_id') : null;

        return $list !== null && PriceList::whereKey($list)->where('is_active', true)->exists() ? (int) $list : null;
    }

    /**
     * The price a part gets from what it cost, when nobody typed one: the first
     * price rule that fits, or else the one mark-up of the shop.
     *
     * @return array{price: ?float, source: string, markup: float, rule: ?PriceRule, min_markup: ?float}
     */
    public function fromCost(?Part $part, float $cost, ?Customer $customer = null, ?int $branchId = null): array
    {
        $rules = $this->rules->today($branchId);

        return $this->costPlus($rules->isEmpty() ? null : $this->rules->firstFor($rules, $part, $cost, $customer?->customer_group_id, $this->rules->parents()), $cost, $branchId, fn () => $this->rateFor($part?->id));
    }

    /**
     * fromCost() for many parts at a cost that is given, in a handful of queries.
     *
     * @param  array<int, float>  $costs  part => cost
     * @return array<int, array{price: ?float, source: string, markup: float, rule: ?PriceRule, min_markup: ?float}>
     */
    public function manyFromCost(array $costs, ?int $groupId = null, ?int $branchId = null): array
    {
        $ids = array_keys($costs);
        $rules = $this->rules->today($branchId);
        $parts = $rules->isEmpty() ? collect() : Part::withTrashed()->whereIn('id', $ids)->get(['id', 'category_id', 'brand_id'])->keyBy('id');
        $parents = $rules->isEmpty() ? [] : $this->rules->parents();
        $tax = $rules->isEmpty() ? [] : $this->tax->many($ids);
        $normal = $this->vatRate();
        $answers = [];
        foreach ($costs as $id => $cost) {
            $rule = $rules->isEmpty() ? null : $this->rules->firstFor($rules, $parts->get($id), $cost, $groupId, $parents);
            $answers[$id] = $this->costPlus($rule, $cost, $branchId, fn () => $normal > 0 ? $this->tax->rate($tax[$id]['vat_type'] ?? 'standard', $normal) : 0.0);
        }

        return $answers;
    }

    /** @param callable(): float $rate */
    private function costPlus(?PriceRule $rule, float $cost, ?int $branchId, callable $rate): array
    {
        if ($rule) {
            return ['price' => $this->rules->price($rule, $cost, $rate()), 'source' => 'rule', 'markup' => (float) $rule->markup_pct, 'rule' => $rule, 'min_markup' => $rule->min_markup_pct === null ? null : (float) $rule->min_markup_pct];
        }
        $markup = (float) $this->settings->get('sales.default_markup_pct', $branchId);
        $auto = $cost > 0 && (bool) $this->settings->get('sales.auto_price_from_cost');

        return ['price' => $auto ? round($cost * (1 + $markup / 100), 2) : null, 'source' => $auto ? 'auto' : 'none', 'markup' => $markup, 'rule' => null, 'min_markup' => null];
    }

    /**
     * The same answers as resolve(), for many parts in a handful of queries.
     *
     * @param  list<int>  $ids
     * @return array<int, array{price: ?float, cost: float, source: string, min_markup: ?float}>
     */
    public function many(array $ids, ?Customer $customer, int $branchId): array
    {
        $ids = array_values(array_unique($ids));
        $lists = array_values(array_unique(array_filter([$customer?->effectivePriceList()?->id, $this->listOfBranch($branchId), PriceList::where('is_default', true)->value('id')])));
        $listed = PriceListItem::whereIn('price_list_id', $lists)->whereIn('part_id', $ids)->get(['price_list_id', 'part_id', 'price'])->groupBy('part_id');
        $average = StockLevel::where('branch_id', $branchId)->whereIn('part_id', $ids)->pluck('average_cost', 'part_id');
        $supplier = [];
        $costs = SupplierPriceList::where('status', 'active')->whereHas('items', fn ($q) => $q->whereIn('part_id', $ids))
            ->with(['items' => fn ($q) => $q->whereIn('part_id', $ids)])->latest('effective_date')->get();
        foreach ($costs as $list) {
            foreach ($list->items as $item) {
                $supplier[$item->part_id] ??= (float) $item->cost_price;
            }
        }
        $rules = $this->rules->today($branchId);
        $specials = $this->specials->today();
        $plain = $rules->isEmpty() && $specials->isEmpty();
        $parts = $plain ? collect() : Part::withTrashed()->whereIn('id', $ids)->get(['id', 'category_id', 'brand_id'])->keyBy('id');
        $parents = $plain ? [] : $this->rules->parents();
        $tax = $plain ? [] : $this->tax->many($ids);
        $normal = $this->vatRate();
        $own = $customer?->effectivePriceList()?->id;
        $theirs = $own !== null && ! in_array($own, array_filter([$this->listOfBranch($branchId), PriceList::where('is_default', true)->value('id')]), true) ? $own : null;

        $answers = [];
        foreach ($ids as $id) {
            $cost = round((float) ($average[$id] ?? 0) ?: ($supplier[$id] ?? 0.0), 4);
            $price = null;
            foreach ($lists as $list) {
                $price ??= $listed->get($id)?->firstWhere('price_list_id', $list)?->price;
            }
            $rule = $rules->isEmpty() ? null : $this->rules->firstFor($rules, $parts->get($id), $cost, $customer?->customer_group_id, $parents);
            $byCost = $this->costPlus($rule, $cost, $branchId, fn () => $normal > 0 ? $this->tax->rate($tax[$id]['vat_type'] ?? 'standard', $normal) : 0.0);
            $answers[$id] = ['price' => $price !== null ? (float) $price : $byCost['price'], 'cost' => $cost, 'source' => $price !== null ? 'list' : $byCost['source'], 'min_markup' => $byCost['min_markup']];
            if ($specials->isEmpty() || $answers[$id]['price'] === null) {
                continue;
            }
            $everybody = $answers[$id]['price'];
            if ($customer) { // without their own list and the rules for their group
                $everybody = null;
                foreach (array_diff($lists, [$theirs]) as $list) {
                    $everybody ??= $listed->get($id)?->firstWhere('price_list_id', $list)?->price;
                }
                $everybody = $everybody !== null ? (float) $everybody : $this->costPlus($rules->isEmpty() ? null : $this->rules->firstFor($rules, $parts->get($id), $cost, null, $parents), $cost, $branchId, fn () => $this->tax->rate($tax[$id]['vat_type'] ?? 'standard', $normal))['price'];
            }
            $best = $everybody === null ? null : $this->specials->best($specials, $parts->get($id), $everybody, $cost, $normal > 0 ? $this->tax->rate($tax[$id]['vat_type'] ?? 'standard', $normal) : 0.0, $parents, $branchId, $byCost['min_markup']);
            if ($best && $best['price'] < $answers[$id]['price']) {
                $answers[$id] = ['price' => $best['price'], 'source' => 'special', 'special' => $best['name'], 'was' => $answers[$id]['price']] + $answers[$id];
            }
        }

        return $answers;
    }

    /**
     * Purchase cost for a part (VAT-exclusive): its average cost at the branch
     * (or the highest average cost across branches when none is given), falling
     * back to the latest active supplier cost. Zero means no known cost.
     */
    public function costFor(int $partId, ?int $branchId = null): float
    {
        $avco = (float) StockLevel::where('part_id', $partId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->max('average_cost');
        if ($avco > 0) {
            return round($avco, 4);
        }

        $cost = SupplierPriceList::where('status', 'active')
            ->whereHas('items', fn ($q) => $q->where('part_id', $partId))
            ->with(['items' => fn ($q) => $q->where('part_id', $partId)])
            ->latest('effective_date')->first()?->items->first()?->cost_price;

        return $cost ? round((float) $cost, 4) : 0.0;
    }

    /** 0 when the business is not registered for VAT. The one place to ask. */
    public function vatRate(): float
    {
        return app(FeatureService::class)->enabled('money.vat') ? (float) $this->settings->get('tax.vat_rate_default') : 0.0;
    }

    /** The rate for one part. `$normal`: the normal rate of that day, when it is not today's. */
    public function rateFor(?int $partId, ?float $normal = null): float
    {
        $normal ??= $this->vatRate();

        return $normal > 0 ? $this->tax->rate($this->tax->typeOf($partId), $normal) : 0.0;
    }

    /**
     * computeLine() for a line of a document. A kit's line brings its own share of the kit price (`fixed`).
     * `$vatRate` is the normal rate; a zero-rated or exempt part still has none.
     */
    public function lineMaths(array $line, ?float $vatRate = null): array
    {
        $own = $line['fixed'] ?? null;
        $type = $line['vat_type'] ?? $this->tax->typeOf(isset($line['part_id']) ? (int) $line['part_id'] : null);
        $rate = $this->tax->rate($type, $vatRate ?? $this->vatRate());
        if ($own === null) {
            return $this->computeLine((float) $line['qty'], (float) $line['unit_price'], (float) ($line['discount_pct'] ?? 0), $rate) + ['vat_type' => $type];
        }
        $vat = isset($own['rate']) && abs($own['rate'] - $rate) > 0.001 ? round($own['excl'] * $rate / 100, 2) : $own['vat'];

        return ['discount_amount' => $own['discount'] ?? 0.0, 'line_total_excl' => $own['excl'], 'vat_rate' => $rate, 'vat_amount' => $vat, 'line_total_incl' => round($own['excl'] + $vat, 2), 'vat_type' => $type];
    }

    /**
     * VAT of a whole document. Where the law works it out on the total for each
     * rate (country fact `vat_on`: ZIMRA), the few cents between that and the sum
     * of the lines go into the largest line. What the customer pays never changes.
     *
     * @param  list<array>  $maths  results of lineMaths(), one for each line
     */
    public function settle(array $maths): array
    {
        if ($this->country->fact('vat_on') !== 'total') {
            return $maths;
        }
        $rates = [];
        foreach ($maths as $i => $m) {
            if ($m['vat_rate'] > 0) {
                $rates[(string) (float) $m['vat_rate']][] = $i;
            }
        }
        foreach ($rates as $rate => $which) {
            $incl = array_sum(array_map(fn ($i) => $maths[$i]['line_total_incl'], $which));
            $off = round(round($incl * $rate / (100 + $rate), 2) - array_sum(array_map(fn ($i) => $maths[$i]['vat_amount'], $which)), 2);
            if ($off != 0.0) {
                usort($which, fn ($a, $b) => $maths[$b]['line_total_incl'] <=> $maths[$a]['line_total_incl']);
                $maths[$which[0]]['vat_amount'] = round($maths[$which[0]]['vat_amount'] + $off, 2);
                $maths[$which[0]]['line_total_excl'] = round($maths[$which[0]]['line_total_excl'] - $off, 2);
            }
        }

        return $maths;
    }

    /** Line maths shared by every sales document. */
    public function computeLine(float $qty, float $unitPriceExcl, float $discountPct, ?float $vatRate = null): array
    {
        $vatRate ??= $this->vatRate();
        $gross = $qty * $unitPriceExcl;
        $discount = round($gross * $discountPct / 100, 2);
        $excl = round($gross - $discount, 2);
        $vat = round($excl * $vatRate / 100, 2);

        return [
            'discount_amount' => $discount,
            'line_total_excl' => $excl,
            'vat_rate' => $vatRate,
            'vat_amount' => $vat,
            'line_total_incl' => round($excl + $vat, 2),
        ];
    }
}
