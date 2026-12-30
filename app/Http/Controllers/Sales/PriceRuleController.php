<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Part;
use App\Models\PartBrand;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PriceRule;
use App\Services\BranchContext;
use App\Services\BusinessRules;
use App\Services\CurrencyService;
use App\Services\PriceRuleService;
use App\Services\PricingService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Price rules (docs/modules/02-sales-pos/2.13-price-rules.md). */
class PriceRuleController extends Controller
{
    public function __construct(private readonly PriceRuleService $rules) {}

    public function index(SettingsService $settings, PricingService $pricing): Response
    {
        $parents = $this->rules->parents();
        $all = PriceRule::with('category:id,name', 'brand:id,name', 'customerGroup:id,name', 'branch:id,name')->orderBy('position')->orderBy('id')->get();
        $typed = PriceListItem::whereIn('price_list_id', PriceList::where('is_default', true)->select('id'))->select('part_id');

        return Inertia::render('Sales/PriceRules', [
            'rules' => $all->map(function (PriceRule $r, int $i) use ($all, $parents, $typed) {
                $covered = $r->is_active ? $this->rules->coveredBy($r, $all->take($i), $parents) : null;

                return $r->only(['id', 'category_id', 'brand_id', 'customer_group_id', 'branch_id', 'rounding', 'is_active']) + [
                    'cost_from' => $r->cost_from === null ? null : (float) $r->cost_from, 'cost_to' => $r->cost_to === null ? null : (float) $r->cost_to,
                    'markup_pct' => (float) $r->markup_pct, 'min_markup_pct' => $r->min_markup_pct === null ? null : (float) $r->min_markup_pct,
                    'starts_on' => $r->starts_on?->toDateString(), 'ends_on' => $r->ends_on?->toDateString(),
                    'says' => $this->rules->say($r), 'covered_by' => $covered ? $all->search($covered) + 1 : null,
                    'parts' => Part::active()->whereNotIn('id', $typed)->when($r->brand_id, fn ($q) => $q->where('brand_id', $r->brand_id))
                        ->when($r->category_id, fn ($q) => $q->whereIn('category_id', $this->rules->branchOf($r->category_id, $parents)))->count(),
                ];
            }),
            'usual' => ['on' => (bool) $settings->get('sales.auto_price_from_cost'), 'pct' => (float) $settings->get('sales.default_markup_pct')],
            'typedPrices' => PriceListItem::whereIn('part_id', Part::active()->select('id'))->whereIn('price_list_id', PriceList::where('is_default', true)->select('id'))->count(),
            'categories' => $this->tree($parents),
            'brands' => PartBrand::active()->orderBy('name')->get(['id', 'name']),
            'groups' => CustomerGroup::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'roundings' => collect(PriceRule::ROUNDING)->map(fn (string $label, $key) => ['key' => (string) $key, 'label' => $label])->values(),
            'vatRate' => $pricing->vatRate(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PriceRule::create($this->read($request) + ['position' => (int) PriceRule::max('position') + 1]);

        return back()->with('success', 'The rule is saved. It counts from the next price.');
    }

    public function update(Request $request, PriceRule $rule): RedirectResponse
    {
        $rule->update($this->read($request));

        return back()->with('success', 'The rule is changed.');
    }

    public function destroy(PriceRule $rule): RedirectResponse
    {
        $rule->delete();

        return back()->with('success', 'The rule is gone.');
    }

    public function move(Request $request, PriceRule $rule): RedirectResponse
    {
        $up = $request->validate(['to' => ['required', 'in:up,down']])['to'] === 'up';
        DB::transaction(function () use ($rule, $up) {
            $ids = PriceRule::orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $at = array_search($rule->id, $ids, true);
            $other = $at + ($up ? -1 : 1);
            if (isset($ids[$other])) {
                [$ids[$at], $ids[$other]] = [$ids[$other], $ids[$at]];
            }
            foreach ($ids as $i => $id) {
                PriceRule::whereKey($id)->update(['position' => $i + 1]);
            }
        });

        return back();
    }

    /** The price of one part, and why. */
    public function try(Request $request, PricingService $pricing, BusinessRules $limits, BranchContext $branches): JsonResponse
    {
        $data = $request->validate(['part_id' => ['required', 'exists:parts,id'], 'customer_id' => ['nullable', 'exists:customers,id']]);
        $part = Part::findOrFail($data['part_id']);
        $customer = isset($data['customer_id']) ? Customer::find($data['customer_id']) : null;
        $branch = $branches->current()->id;
        $answer = $pricing->resolve($part, $customer, $branch);
        $rate = $pricing->rateFor($part->id);
        $incl = fn (float $excl) => $pricing->computeLine(1, $excl, 0, $rate)['line_total_incl'];
        $lowest = $limits->lowestMarkup($branch, $answer['min_markup']);

        return response()->json([
            'part' => $part->part_number, 'description' => $part->description,
            'price' => $answer['price'] === null ? null : $incl($answer['price']),
            'cost' => $answer['cost'], 'rule_id' => $answer['rule']?->id,
            'why' => match ($answer['source']) {
                'special' => "The special {$answer['special']} counts today. Without it: ".app(CurrencyService::class)->say($incl($answer['was'])).'.',
                'list' => 'Its price is on the list '.PriceList::whereKey($answer['list_id'])->value('name').'. Rules do not change that.',
                'rule' => $this->rules->say($answer['rule']->load('category', 'brand', 'customerGroup', 'branch')).'.',
                'auto' => 'No rule fits, so it is cost plus '.$answer['markup'].'%, as for all parts.',
                default => $answer['cost'] > 0 ? 'No rule fits, and there is no mark-up for all parts.' : 'We do not know yet what it costs us.',
            },
            'lowest' => $lowest !== null && $answer['cost'] > 0 ? $incl(round($answer['cost'] * (1 + $lowest / 100), 2)) : null,
        ]);
    }

    private function read(Request $request): array
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'exists:part_categories,id'], 'brand_id' => ['nullable', 'exists:part_brands,id'],
            'customer_group_id' => ['nullable', 'exists:customer_groups,id'], 'branch_id' => ['nullable', 'exists:branches,id'],
            'cost_from' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'cost_to' => ['nullable', 'numeric', 'gt:0', 'max:9999999999', ...($request->filled('cost_from') ? ['gt:cost_from'] : [])],
            'markup_pct' => ['required', 'numeric', 'min:0', 'max:1000'], 'min_markup_pct' => ['nullable', 'numeric', 'min:0', 'lte:markup_pct'],
            'rounding' => ['required', Rule::in(array_map('strval', array_keys(PriceRule::ROUNDING)))],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])], 'is_active' => ['boolean'],
        ], ['cost_to.gt' => 'This must be more than the first amount.', 'min_markup_pct.lte' => 'The lowest cannot be more than the usual price of this rule.', 'ends_on.after_or_equal' => 'The last day is before the first.', 'markup_pct.required' => 'How much goes on top of the cost?']);

        return array_intersect_key($data, array_flip((new PriceRule)->getFillable()));
    }

    /** @return list<array{id:int,name:string,depth:int}> part types, each under the one it belongs to */
    private function tree(array $parents): array
    {
        $names = PartCategory::orderBy('sort_order')->orderBy('name')->pluck('name', 'id');
        $out = [];
        $walk = function (?int $under, int $depth) use (&$walk, &$out, $names, $parents) {
            foreach ($names as $id => $name) {
                if (($parents[$id] ?? null) === $under && $depth < 6) {
                    $out[] = ['id' => $id, 'name' => $name, 'depth' => $depth];
                    $walk($id, $depth + 1);
                }
            }
        };
        $walk(null, 0);

        return $out;
    }
}
