<?php

namespace App\Services;

use App\Exceptions\KitException;
use App\Models\Customer;
use App\Models\Kit;
use App\Models\KitLine;
use App\Models\LabourCode;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PartFitment;
use App\Models\StockLevel;
use Illuminate\Support\Collection;

/**
 * Service kits (docs/product/05-service-kits.md). explode() is the only way a
 * kit becomes document lines: it chooses the parts, prices them through
 * PricingService and shares a kit price to the cent. The screens call workOut()
 * first, with the same answers, so what is shown is what is posted.
 *
 * `picks` holds what the seller chose, by kit line id: ['part_id' => 5] uses
 * another part, ['off' => true] leaves the line out.
 */
class KitService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly FeatureService $features,
    ) {}

    /**
     * Document lines for this kit, ready to post.
     *
     * @throws KitException when it cannot be sold like this
     */
    public function explode(Kit $kit, int $branchId, ?Customer $customer, string $ref, string $level = 'good', float $qty = 1, array $picks = []): array
    {
        if (! $this->features->enabled('sales.kits', $branchId)) {
            throw new KitException('Service kits are switched off for this shop.');
        }
        $work = $this->workOut($kit, $branchId, $customer, $level, $qty, $picks);
        if ($work['problem']) {
            throw new KitException("{$kit->name}: {$work['problem']}", ['kit' => $kit->id]);
        }

        return array_map(fn (array $l) => [
            'part_id' => $l['part_id'], 'description' => $l['description'], 'qty' => $l['qty'], 'unit_price' => $l['unit_price'], 'discount_pct' => $l['discount_pct'],
            'fixed' => ['excl' => $l['excl'], 'vat' => $l['vat'], 'discount' => $l['discount']],
            'kit_id' => $kit->id, 'kit_ref' => $ref, 'kit_name' => $kit->called($work['level']), 'kit_swapped' => $l['swapped'], 'cost' => $l['cost'],
        ], array_values(array_filter($work['lines'], fn (array $l) => ! $l['off'] && $l['part_id'])));
    }

    /** Everything a screen shows about this kit now: lines, price, how many can be made, and what still stops it. */
    public function workOut(Kit $kit, int $branchId, ?Customer $customer, string $level = 'good', float $qty = 1, array $picks = []): array
    {
        $kit->loadMissing('lines.options', 'lines.labourCode', 'lines.category:id,name');
        $level = $kit->has_levels && isset(Kit::LEVELS[$level]) ? $level : 'good';
        $qty = max(0.01, round($qty, 2));
        $problem = null;

        // 1. Which part is on each line.
        $lines = [];
        foreach ($kit->lines->whereIn('type', ['part', 'choose']) as $line) {
            $pick = $picks[$line->id] ?? [];
            $usual = $line->type === 'part' ? $line->partAt($level) : null;
            $choices = $line->type === 'choose' ? $this->choices($line, $branchId) : null;
            $chosen = ((int) ($pick['part_id'] ?? 0)) ?: null;
            $off = (bool) ($pick['off'] ?? false);

            if ($line->type === 'choose') {
                if ($chosen && ! $choices->contains('id', $chosen)) {
                    $problem ??= "choose one of the listed parts for {$this->nameOf($line)}.";
                    $chosen = null;
                }
                $chosen ??= $choices->count() === 1 ? $choices[0]['id'] : null;
                $problem ??= $chosen || $off ? null : ($choices->isEmpty() ? "we have no {$this->nameOf($line)}. Leave it out or choose another kit." : "choose the {$this->nameOf($line)}.");
            } elseif ($chosen && $chosen !== $usual && ! $line->may_swap) {
                $problem ??= 'this part of the kit may not be changed.';
                $chosen = null;
            }

            $lines[] = ['line_id' => $line->id, 'type' => $line->type, 'part_id' => $chosen ?? $usual, 'usual_id' => $usual, 'per_kit' => (float) $line->qty,
                'qty' => round((float) $line->qty * $qty, 2), 'off' => $off, 'swapped' => $line->type === 'part' && $chosen !== null && $chosen !== $usual,
                'may_swap' => $line->may_swap, 'name' => $this->nameOf($line), 'choices' => $choices?->all()];
        }

        // 2. What each part costs the customer on its own.
        $ids = array_values(array_unique(array_filter([...array_column($lines, 'part_id'), ...array_column($lines, 'usual_id')])));
        $parts = Part::whereIn('id', $ids)->get()->keyBy('id');
        $prices = $this->pricing->many($ids, $customer, $branchId);
        $levels = StockLevel::with('binLocation:id,code')->where('branch_id', $branchId)->whereIn('part_id', $ids)->get()->keyBy('part_id');
        $deposits = $this->features->enabled('sales.cores');
        $tax = app(PartTax::class)->many($ids);
        foreach ($lines as &$l) {
            $part = $parts->get($l['part_id']);
            $price = $prices[$l['part_id'] ?? 0]['price'] ?? null;
            $l += ['vat_type' => $tax[$l['part_id'] ?? 0]['vat_type'] ?? 'standard', 'part_number' => $part?->part_number, 'description' => $part?->description ?? $l['name'], 'unit_price' => (float) ($price ?? 0), 'discount_pct' => 0.0, 'discount' => 0.0,
                'excl' => 0.0, 'vat' => 0.0, 'deposit_unit' => $deposits ? (float) ($part?->deposit_amount ?? 0) : 0.0, 'cost' => round(($prices[$l['part_id'] ?? 0]['cost'] ?? 0) * $l['qty'], 2),
                'available' => round((float) ($levels->get($l['part_id'])?->qty_available ?? 0), 2), 'bin' => $levels->get($l['part_id'])?->binLocation?->code];
            if (! $l['off'] && $l['part_id'] && ! $part?->is_active) {
                $problem ??= ($part?->part_number ?? 'a part').' is no longer sold. Change the kit first.';
            } elseif (! $l['off'] && $l['part_id'] && $price === null) {
                $problem ??= "{$part->part_number} has no selling price yet.";
            }
        }
        unset($l);

        $selling = array_keys(array_filter($lines, fn ($l) => ! $l['off'] && $l['part_id']));
        if ($selling === []) {
            $problem ??= 'it has no parts to sell.';
        }

        // 3. The kit's own price, only when the whole kit is taken.
        $whole = count($selling) === count($lines);
        $normal = $this->priceLines($lines, $selling, 0.0);
        if ($whole && $kit->pricing === 'less_pct') {
            $this->priceLines($lines, $selling, (float) $kit->less_pct);
        } elseif ($whole && $kit->pricing === 'one_price') {
            $target = round((float) ($kit->{"price_{$level}"} ?? $kit->price_good) * $qty, 2);
            foreach ($selling as $i) { // a dearer part than the kit's own is paid for
                if ($lines[$i]['swapped']) {
                    $usual = $this->pricing->computeLine($lines[$i]['qty'], (float) ($prices[$lines[$i]['usual_id']]['price'] ?? 0), 0, $this->pricing->rateFor($lines[$i]['usual_id']))['line_total_incl'];
                    $target += max(0, round($lines[$i]['excl'] + $lines[$i]['vat'] - $usual, 2));
                }
            }
            $target > 0 ? $this->share($lines, $selling, round($target, 2)) : $problem ??= 'it has no price yet.';
        }

        $excl = round(array_sum(array_column($lines, 'excl')), 2);
        $vat = round(array_sum(array_column($lines, 'vat')), 2);
        $cost = round(array_sum(array_map(fn ($i) => $lines[$i]['cost'], $selling)), 2);
        if ($problem === null && $excl < $cost - 0.004) {
            $problem = 'its price is lower than what the parts cost. Change the price of the kit.';
        }

        $make = $this->canMake($lines);

        return [
            'id' => $kit->id, 'code' => $kit->code, 'name' => $kit->name, 'called' => $kit->called($level), 'level' => $level, 'has_levels' => $kit->has_levels,
            'qty' => $qty, 'lines' => $lines, 'whole' => $whole,
            'labour' => $kit->lines->where('type', 'labour')->map(fn (KitLine $l) => ['line_id' => $l->id, 'labour_code_id' => $l->labour_code_id, 'description' => $this->nameOf($l), 'hours' => round((float) $l->qty * $qty, 2)])->values()->all(),
            'notes' => $kit->lines->where('type', 'note')->pluck('description')->values()->all(),
            'deposit' => ExchangeDepositService::total(array_filter($lines, fn ($l) => ! $l['off'] && $l['part_id'])),
            'excl' => $excl, 'vat' => $vat, 'incl' => round($excl + $vat, 2), 'normal_incl' => $normal, 'cost' => $cost,
            'can_make' => $make['count'], 'short_part' => $make['part'], 'problem' => $problem ? ucfirst($problem) : null,
        ];
    }

    /** The three prices side by side. */
    public function levels(Kit $kit, int $branchId, ?Customer $customer, float $qty = 1, array $picks = []): array
    {
        if (! $kit->has_levels) {
            return [];
        }

        return collect(Kit::LEVELS)->map(function (string $label, string $level) use ($kit, $branchId, $customer, $qty, $picks) {
            $work = $this->workOut($kit, $branchId, $customer, $level, $qty, $picks);

            return ['level' => $level, 'label' => $label, 'incl' => $work['incl'], 'can_make' => $work['can_make']];
        })->values()->all();
    }

    /**
     * How many of this kit the branch can make now, and the part that runs out first.
     *
     * @return array{count: ?int, part: ?string} count null when nothing in it is counted
     */
    public function availability(Kit $kit, int $branchId, string $level = 'good'): array
    {
        $work = $this->workOut($kit, $branchId, null, $level);

        return ['count' => $work['can_make'], 'part' => $work['short_part']];
    }

    private function canMake(array $lines): array
    {
        $need = [];
        foreach ($lines as $l) {
            if ($l['off']) {
                continue;
            }
            // Not chosen yet: the part we have most of decides.
            $id = $l['part_id'] ?? 'line'.$l['line_id'];
            $there = $l['part_id'] ? $l['available'] : max([0, ...array_column($l['choices'] ?? [], 'available')]);
            $need[$id] ??= ['per' => 0.0, 'there' => $there, 'name' => $l['part_number'] ?? $l['name']];
            $need[$id]['per'] += $l['per_kit'];
        }
        $best = ['count' => null, 'part' => null];
        foreach ($need as $n) {
            $count = (int) floor(max(0, $n['there']) / max(0.01, $n['per']) + 0.0001);
            if ($best['count'] === null || $count < $best['count']) {
                $best = ['count' => $count, 'part' => $n['name']];
            }
        }

        return $best;
    }

    /** Prices every line on its own, less a percentage. Returns the total with VAT. */
    private function priceLines(array &$lines, array $which, float $less): float
    {
        $total = 0.0;
        foreach ($which as $i) {
            $m = $this->pricing->computeLine($lines[$i]['qty'], $lines[$i]['unit_price'], $less, $this->pricing->rateFor($lines[$i]['part_id']));
            $lines[$i] = ['discount_pct' => $less, 'discount' => $m['discount_amount'], 'excl' => $m['line_total_excl'], 'vat' => $m['vat_amount']] + $lines[$i];
            $total += $m['line_total_incl'];
        }

        return round($total, 2);
    }

    /** One price (VAT included) over the lines, in proportion to what each costs on its own; the last line takes the cents. */
    private function share(array &$lines, array $which, float $target): void
    {
        $weight = array_sum(array_map(fn ($i) => $lines[$i]['excl'], $which));
        if ($weight <= 0) {
            return;
        }
        $left = $target;
        foreach ($which as $n => $i) {
            $incl = $n === array_key_last($which) ? $left : min($left, round($target * $lines[$i]['excl'] / $weight, 2));
            $left = round($left - $incl, 2);
            $excl = round($incl / (1 + $this->pricing->rateFor($lines[$i]['part_id']) / 100), 2);
            $lines[$i] = ['excl' => $excl, 'vat' => round($incl - $excl, 2), 'unit_price' => round($excl / $lines[$i]['qty'], 2), 'discount' => 0.0, 'discount_pct' => 0.0] + $lines[$i];
        }
    }

    /** What the seller may choose from, what is on the shelf first. */
    private function choices(KitLine $line, int $branchId): Collection
    {
        $parts = Part::active()->where('is_discontinued', false)
            ->when($line->category_id, fn ($q, $id) => $q->whereHas('category', fn ($c) => $c->where('id', $id)->orWhere('parent_id', $id)))
            ->when($line->find_words, fn ($q, $words) => $q->search($words))
            ->with(['stockLevels' => fn ($q) => $q->where('branch_id', $branchId)])
            ->orderByRaw('(SELECT CASE WHEN COALESCE(MAX(sl.qty_on_hand - sl.qty_reserved), 0) > 0 THEN 0 ELSE 1 END FROM stock_levels sl WHERE sl.part_id = parts.id AND sl.branch_id = ?)', [$branchId])
            ->orderBy('description')->limit(30)->get();

        return $parts->map(fn (Part $p) => ['id' => $p->id, 'part_number' => $p->part_number, 'description' => $p->description, 'available' => round((float) ($p->stockLevels->first()?->qty_available ?? 0), 2)])->values();
    }

    private function nameOf(KitLine $line): string
    {
        return $line->description ?: match ($line->type) {
            'choose' => trim(mb_strtolower($line->category?->name ?? 'part').' '.$line->find_words),
            'labour' => $line->labourCode?->description ?? 'Labour',
            default => 'part',
        };
    }

    /** Kits for this car, the closest match first. */
    public function forCar(int $branchId, int $makeId, ?int $modelId = null, ?int $variantId = null, ?int $year = null): Collection
    {
        if (! $this->features->enabled('sales.kits', $branchId)) {
            return collect();
        }

        return Kit::at($branchId)->whereHas('fitments', fn ($q) => $q->forVehicle($makeId, $modelId, $variantId, $year))
            ->with(['fitments' => fn ($q) => $q->forVehicle($makeId, $modelId, $variantId, $year)])->limit(30)->get()
            ->sortByDesc(fn (Kit $k) => $k->fitments->max(fn ($f) => ($f->variant_id ? 2 : 0) + ($f->model_id ? 1 : 0)))->take(12)->values();
    }

    /** One line each for a search result. */
    public function cards(Collection $kits, int $branchId, ?Customer $customer): array
    {
        return $kits->map(function (Kit $kit) use ($branchId, $customer) {
            $work = $this->workOut($kit, $branchId, $customer);

            return ['id' => $kit->id, 'code' => $kit->code, 'name' => $kit->name, 'parts' => count($work['lines']), 'from' => $work['incl'], 'has_levels' => $kit->has_levels,
                'to_choose' => collect($work['lines'])->contains(fn ($l) => $l['type'] === 'choose' && ! $l['part_id']), 'can_make' => $work['can_make'], 'short_part' => $work['short_part']];
        })->all();
    }

    /**
     * *Build it for me*: lines for this car and this kind of work, from the parts known to fit it
     * (config/kits.php). The user confirms; nothing is saved here.
     */
    public function suggestFor(string $template, int $branchId, int $makeId, ?int $modelId = null, ?int $variantId = null, ?int $year = null): array
    {
        $fits = PartFitment::forVehicle($makeId, $modelId, $variantId, $year)->pluck('part_id')->unique();
        $lines = [];
        foreach (config("kits.templates.{$template}.lines", []) as $want) {
            if ($want['type'] === 'labour') {
                $code = LabourCode::active()->where('description', 'like', "%{$want['words']}%")->orderBy('id')->first();
                $lines[] = ['type' => 'labour', 'labour_code_id' => $code?->id, 'description' => $code?->description ?? $want['label'], 'qty' => (float) ($code?->standard_hours ?: $want['qty'])];

                continue;
            }
            $of = fn () => Part::active()->where('is_discontinued', false)->whereHas('category', fn ($q) => $q->where('code', $want['category']));
            if ($want['type'] === 'choose') {
                $category = PartCategory::where('code', $want['category'])->first();
                $lines[] = ['type' => 'choose', 'category_id' => $category?->id, 'category' => $category?->name, 'find_words' => '', 'description' => $want['label'], 'qty' => $want['qty'], 'missing' => $category === null];

                continue;
            }
            $found = $of()->whereIn('id', $fits)->with(['stockLevels' => fn ($q) => $q->where('branch_id', $branchId)])->limit(50)->get()
                ->sortByDesc(fn (Part $p) => (float) ($p->stockLevels->first()?->qty_available ?? 0))->values();
            $part = $found->first();
            $lines[] = ['type' => 'part', 'part_id' => $part?->id, 'part_number' => $part?->part_number, 'description' => $part?->description ?? $want['label'], 'wanted' => $want['label'],
                'qty' => $want['qty'], 'may_swap' => true, 'missing' => $part === null, 'others' => max(0, $found->count() - 1)];
        }

        return $lines;
    }
}
