<?php

namespace App\Services;

use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceRule;
use Illuminate\Support\Collection;

/**
 * Which price rule fits a part, and the price it gives. Only PricingService
 * asks this for a sale; everything else asks PricingService.
 */
class PriceRuleService
{
    private const ENDINGS = ['95' => 0.95, '99' => 0.99, 'whole' => 0.0];

    public function __construct(private readonly FeatureService $features, private readonly CurrencyService $currency) {}

    /** The rules that count today at this branch, first one first. Without a branch: those of every branch. */
    public function today(?int $branchId): Collection
    {
        if (! $this->features->enabled('sales.price_rules')) {
            return collect();
        }

        return PriceRule::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($x) => $x->orWhere('branch_id', $branchId)))
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->orderBy('position')->orderBy('id')->get();
    }

    /** @return array<int, ?int> each part type and the one above it */
    public function parents(): array
    {
        return PartCategory::pluck('parent_id', 'id')->all();
    }

    /** @param array<int, ?int> $parents */
    public function firstFor(Collection $rules, ?Part $part, float $cost, ?int $groupId, array $parents): ?PriceRule
    {
        if (! $part || $cost <= 0) {
            return null;
        }

        return $rules->first(fn (PriceRule $r) => ($r->brand_id === null || $r->brand_id === $part->brand_id)
            && ($r->customer_group_id === null || $r->customer_group_id === $groupId)
            && ($r->cost_from === null || $cost >= (float) $r->cost_from)
            && ($r->cost_to === null || $cost < (float) $r->cost_to)
            && ($r->category_id === null || $this->under($part->category_id, $r->category_id, $parents)));
    }

    /** The price before VAT. `$vatRate` is that of the part, because the ending is on what the customer sees. */
    public function price(PriceRule $rule, float $cost, float $vatRate): float
    {
        $plain = round($cost * (1 + (float) $rule->markup_pct / 100), 2);
        if (! isset(self::ENDINGS[$rule->rounding])) {
            return $plain;
        }
        $end = self::ENDINGS[$rule->rounding];
        $target = floor($this->incl($plain, $vatRate)) + $end;
        while ($target < $this->incl($plain, $vatRate) - 0.004) {
            $target++;
        }
        for ($try = 0; $try < 20; $try++, $target++) { // whole cents before VAT cannot give every ending
            $excl = round($target / (1 + $vatRate / 100), 2);
            if (abs($this->incl($excl, $vatRate) - $target) < 0.001) {
                return $excl;
            }
        }

        return $plain;
    }

    private function incl(float $excl, float $rate): float
    {
        return round($excl + round($excl * $rate / 100, 2), 2);
    }

    public function under(?int $category, int $wanted, array $parents): bool
    {
        for ($i = 0; $category !== null && $i < 10; $i++) {
            if ($category === $wanted) {
                return true;
            }
            $category = $parents[$category] ?? null;
        }

        return false;
    }

    /** The rule in words. */
    public function say(PriceRule $r): string
    {
        $from = $r->cost_from === null ? null : $this->currency->say((float) $r->cost_from);
        $to = $r->cost_to === null ? null : $this->currency->say((float) $r->cost_to);
        $which = implode(', ', array_filter([
            $r->category?->name, $r->brand?->name,
            $from && $to ? "that cost {$from} up to {$to}" : ($from ? "that cost {$from} or more" : ($to ? "that cost less than {$to}" : null)),
            $r->customerGroup ? "for {$r->customerGroup->name}" : null, $r->branch ? "at {$r->branch->name}" : null,
        ]));

        return ($which === '' ? 'All parts' : ucfirst($which)).': cost plus '.(float) $r->markup_pct.'%';
    }

    /** An earlier rule that already takes everything this one could: then this one never counts. */
    public function coveredBy(PriceRule $rule, Collection $earlier, array $parents): ?PriceRule
    {
        return $earlier->first(fn (PriceRule $e) => $e->is_active
            && ($e->category_id === null || ($rule->category_id !== null && $this->under($rule->category_id, $e->category_id, $parents)))
            && ($e->brand_id === null || $e->brand_id === $rule->brand_id)
            && ($e->customer_group_id === null || $e->customer_group_id === $rule->customer_group_id)
            && ($e->branch_id === null || $e->branch_id === $rule->branch_id)
            && ($e->cost_from === null || ($rule->cost_from !== null && (float) $rule->cost_from >= (float) $e->cost_from))
            && ($e->cost_to === null || ($rule->cost_to !== null && (float) $rule->cost_to <= (float) $e->cost_to))
            && ($e->starts_on === null || ($rule->starts_on !== null && $rule->starts_on->gte($e->starts_on)))
            && ($e->ends_on === null || ($rule->ends_on !== null && $rule->ends_on->lte($e->ends_on))));
    }

    /** @return list<int> a part type and everything under it */
    public function branchOf(int $categoryId, array $parents): array
    {
        return array_values(array_filter(array_keys($parents), fn (int $id) => $this->under($id, $categoryId, $parents)));
    }
}
