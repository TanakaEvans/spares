<?php

namespace App\Services;

use App\Models\Part;
use App\Models\Promotion;
use Illuminate\Support\Collection;

/**
 * Specials (2.7): for some days a part is cheaper than its normal price. Only
 * PricingService asks this. The normal price is the one everybody pays; whoever
 * has a better price of their own keeps that. A special never goes under what
 * the part cost, or under the lowest price the owner allows.
 */
class Specials
{
    public function __construct(private readonly FeatureService $features, private readonly PriceRuleService $rules) {}

    public function today(): Collection
    {
        return $this->features->enabled('sales.specials') ? Promotion::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()))
            ->orderBy('id')->get() : collect();
    }

    /**
     * The best special for a part, or null when it helps nobody.
     *
     * @param  float  $normal  the normal price before VAT
     * @param  array<int, ?int>  $parents
     * @return array{price: float, name: string}|null
     */
    public function best(Collection $specials, ?Part $part, float $normal, float $cost, float $vatRate, array $parents, ?int $branchId, ?float $minMarkup): ?array
    {
        $best = null;
        foreach ($specials as $s) {
            if (! $part || ($s->applies_to === 'category' && ! $this->rules->under($part->category_id, (int) $s->category_id, $parents))) {
                continue;
            }
            // An amount off is what the customer sees, so it is with VAT.
            $price = $s->type === 'percent' ? $normal * (1 - min(100, (float) $s->value) / 100) : $normal - (float) $s->value / (1 + $vatRate / 100);
            if ($best === null || $price < $best['price']) {
                $best = ['price' => $price, 'name' => $s->name];
            }
        }
        if ($best === null) {
            return null;
        }
        $lowest = $cost * (1 + max(0, (float) app(BusinessRules::class)->lowestMarkup($branchId, $minMarkup)) / 100);
        $best['price'] = round(max($best['price'], $lowest, 0), 2);

        return $best['price'] > 0 && $best['price'] < $normal ? $best : null;
    }
}
