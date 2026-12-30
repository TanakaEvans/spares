<?php

namespace App\Services\Portal;

use App\Models\Customer;
use App\Models\Part;
use App\Models\PartFitment;
use App\Models\PortalUser;
use App\Models\StockLevel;
use App\Services\ExchangeDepositService;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Parts as one customer may see them: their price, and roughly whether we have it. Never a quantity, never a cost. */
class PortalShop
{
    public const PAGE = 30;

    public function __construct(private readonly PricingService $pricing, private readonly SettingsService $settings, private readonly ExchangeDepositService $deposits) {}

    /** @return array{parts: Collection, more: int} */
    public function search(PortalUser $for, string $words, ?int $make, ?int $model, ?int $year): array
    {
        $parts = Part::active()->when($words !== '', fn (Builder $q) => $q->search($words, ourCars: false))
            ->when($make, fn (Builder $q) => $q->whereIn('id', PartFitment::forVehicle($make, $model, null, $year)->select('part_id')));
        $count = (clone $parts)->count();
        $list = $parts->with('supersededBy.newPart:id,part_number')
            ->orderByRaw('(SELECT CASE WHEN COALESCE(MAX(sl.qty_on_hand), 0) > 0 THEN 0 ELSE 1 END FROM stock_levels sl WHERE sl.part_id = parts.id AND sl.branch_id = ?)', [$for->branch_id])
            ->orderBy('part_number')->limit(self::PAGE)->get();

        return ['parts' => $this->present($list, $for->customer, $for->branch_id), 'more' => max(0, $count - $list->count())];
    }

    /** @param  list<int>  $ids */
    public function byId(PortalUser $for, array $ids): Collection
    {
        return $this->present(Part::active()->with('supersededBy.newPart:id,part_number')->whereIn('id', $ids)->get(), $for->customer, $for->branch_id);
    }

    /**
     * What this basket comes to, worked out the way the order will be.
     *
     * @param  list<array{part_id:int,qty:float}>  $lines
     * @return array{subtotal:float,vat:float,deposits:float,total:float}
     */
    public function total(PortalUser $for, array $lines): array
    {
        $prices = $this->byId($for, array_column($lines, 'part_id'))->whereNotNull('price')->pluck('price', 'id');
        $rows = $this->deposits->onLines(array_values(array_map(fn ($l) => ['part_id' => (int) $l['part_id'], 'qty' => (float) $l['qty'], 'unit_price' => $prices[$l['part_id']], 'discount_pct' => 0], array_filter($lines, fn ($l) => isset($prices[$l['part_id']])))));
        $worked = $this->pricing->settle(array_map(fn (array $l) => $this->pricing->lineMaths($l), $rows));
        [$subtotal, $vat, $deposits] = [round(array_sum(array_column($worked, 'line_total_excl')), 2), round(array_sum(array_column($worked, 'vat_amount')), 2), ExchangeDepositService::total($rows)];

        return ['subtotal' => $subtotal, 'vat' => $vat, 'deposits' => $deposits, 'total' => round($subtotal + $vat + $deposits, 2)];
    }

    private function present(Collection $parts, Customer $customer, int $branch): Collection
    {
        $prices = $this->pricing->many($parts->pluck('id')->all(), $customer, $branch);
        $levels = StockLevel::where('branch_id', $branch)->whereIn('part_id', $parts->pluck('id'))->get()->keyBy('part_id');
        $low = (float) $this->settings->get('portal.low_stock', $branch);
        $deposits = collect($this->deposits->onLines($parts->map(fn (Part $p) => ['part_id' => $p->id])->all()))->pluck('deposit_unit', 'part_id');

        return $parts->map(function (Part $p) use ($prices, $levels, $low, $deposits) {
            $price = $prices[$p->id]['price'];
            $price = $price !== null && (float) $price > 0 ? round((float) $price, 2) : null;
            $free = (float) ($levels->get($p->id)?->qty_available ?? 0);

            return [
                'id' => $p->id, 'part_number' => $p->part_number, 'description' => $p->description, 'by_measure' => (bool) $p->sold_by_measure,
                'price' => $price, 'price_incl' => $price === null ? null : (float) $this->pricing->lineMaths(['part_id' => $p->id, 'qty' => 1, 'unit_price' => $price, 'discount_pct' => 0])['line_total_incl'],
                'deposit' => (float) ($deposits[$p->id] ?? 0),
                'stock' => $free <= 0 ? 'order' : ($free <= max($low, (float) ($levels->get($p->id)->reorder_point ?? 0)) ? 'low' : 'in'),
                'replaced_by' => $p->supersededBy?->newPart?->part_number,
            ];
        })->values();
    }
}
