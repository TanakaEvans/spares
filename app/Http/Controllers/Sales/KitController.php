<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Kit;
use App\Models\LabourCode;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Services\BranchContext;
use App\Services\FeatureService;
use App\Services\KitService;
use App\Services\NumberSequenceService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Service kits: setting them up, and working one out for the till, a quote or a job (Module 2.10). */
class KitController extends Controller
{
    use ListQuery;

    public function __construct(private readonly KitService $kits, private readonly BranchContext $branches) {}

    public function index(Request $request): Response
    {
        $kits = $this->listApply(Kit::with('branch:id,name', 'lines', 'fitments.make:id,name', 'fitments.model:id,name')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->search($s))
            ->when($request->string('kind')->toString(), fn ($q, $k) => $q->where('kind', $k))
            ->when($request->string('status')->toString() === 'off', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true)),
            $request, ['sortable' => ['code' => 'code', 'name' => 'name'], 'defaultSort' => ['name' => 'asc']]);

        return Inertia::render('Sales/Kits/Index', [
            'kits' => $kits->pages(25)->withQueryString()->through(function (Kit $kit) {
                $work = $this->kits->workOut($kit, $this->branches->current()->id, null);

                return [
                    'id' => $kit->id, 'code' => $kit->code, 'name' => $kit->name, 'kind' => $kit->kind, 'kind_label' => Kit::KINDS[$kit->kind], 'is_active' => $kit->is_active,
                    'branch' => $kit->branch?->name, 'has_levels' => $kit->has_levels, 'parts' => count($work['lines']), 'price' => $work['incl'], 'cost' => $work['cost'],
                    'can_make' => $work['can_make'], 'short_part' => $work['short_part'], 'problem' => $work['problem'],
                    'cars' => $kit->fitments->map(fn ($f) => trim("{$f->make?->name} ".($f->model?->name ?? '')))->unique()->take(3)->join(', '), 'more_cars' => max(0, $kit->fitments->count() - 3),
                ];
            }),
            'filters' => $this->listFilters($request, ['kind', 'status']),
            'kinds' => Kit::KINDS,
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Kit $kit): Response
    {
        return $this->form($kit);
    }

    private function form(?Kit $kit): Response
    {
        $kit?->load('lines.part:id,part_number,description', 'lines.options.part:id,part_number,description', 'lines.category:id,name', 'fitments', 'box:id,part_number,description');
        $part = fn (?Part $p) => $p ? $p->only('id', 'part_number', 'description') : null;

        return Inertia::render('Sales/Kits/Form', [
            'kit' => $kit ? $kit->only('id', 'code', 'name', 'kind', 'branch_id', 'pricing', 'has_levels', 'service_km', 'service_months', 'notes', 'is_active') + [
                'less_pct' => (float) $kit->less_pct, 'price_good' => $kit->price_good, 'price_better' => $kit->price_better, 'price_best' => $kit->price_best, 'box' => $part($kit->box),
                'lines' => $kit->lines->map(fn ($l) => $l->only('id', 'type', 'part_id', 'category_id', 'find_words', 'labour_code_id', 'description', 'may_swap') + ['qty' => (float) $l->qty, 'part' => $part($l->part),
                    'better' => $part($l->options->firstWhere('level', 'better')?->part), 'best' => $part($l->options->firstWhere('level', 'best')?->part)]),
                'fitments' => $kit->fitments->map->only('make_id', 'model_id', 'variant_id', 'year_from', 'year_to'),
            ] : null,
            'kinds' => Kit::KINDS, 'pricings' => Kit::PRICING,
            'templates' => collect(config('kits.templates'))->map(fn ($t) => ['label' => $t['label'], 'kind' => $t['kind'], 'km' => $t['km'], 'months' => $t['months']]),
            'categories' => PartCategory::active()->orderBy('sort_order')->get(['id', 'name', 'parent_id']),
            'labourCodes' => LabourCode::active()->orderBy('description')->get(['id', 'description', 'standard_hours']),
            'makes' => VehicleMake::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'models' => VehicleModel::where('is_active', true)->orderBy('name')->get(['id', 'name', 'make_id']),
            'branches' => $this->branches->choices(),
            'vatRate' => app(PricingService::class)->vatRate(),
            'packed' => app(FeatureService::class)->enabled('stock.packed_kits'),
            'workshop' => app(FeatureService::class)->enabled('workshop'),
        ]);
    }

    public function store(Request $request, NumberSequenceService $numbers): RedirectResponse
    {
        $kit = $this->save(new Kit(['is_active' => true]), $this->check($request), $numbers);

        return redirect()->route('sales.kits.index')->with('success', "{$kit->name} is ready to sell.");
    }

    public function update(Request $request, Kit $kit, NumberSequenceService $numbers): RedirectResponse
    {
        $this->save($kit, $this->check($request), $numbers);

        return redirect()->route('sales.kits.index')->with('success', "{$kit->name} saved. Sales made before keep what they had.");
    }

    public function copy(Kit $kit, NumberSequenceService $numbers): RedirectResponse
    {
        $copy = DB::transaction(function () use ($kit, $numbers) {
            $kit->load('lines.options', 'fitments');
            $copy = $kit->replicate(['code', 'box_part_id'])->fill(['name' => mb_substr("{$kit->name} (copy)", 0, 120), 'code' => $numbers->next('kit', $this->branches->current()->id)]);
            $copy->save();
            foreach ($kit->lines as $line) {
                $new = $copy->lines()->create($line->only('sort_order', 'type', 'part_id', 'category_id', 'find_words', 'labour_code_id', 'description', 'qty', 'may_swap'));
                $line->options->each(fn ($o) => $new->options()->create($o->only('level', 'part_id')));
            }
            $kit->fitments->each(fn ($f) => $copy->fitments()->create($f->only('make_id', 'model_id', 'variant_id', 'year_from', 'year_to')));

            return $copy;
        });

        return redirect()->route('sales.kits.edit', $copy)->with('success', 'Copied. Change the name and the parts, then save.');
    }

    public function toggle(Kit $kit): RedirectResponse
    {
        $kit->update(['is_active' => ! $kit->is_active]);

        return back()->with('success', $kit->is_active ? "{$kit->name} is on sale again." : "{$kit->name} is no longer sold.");
    }

    /** Kits by name, number or car, for a search box. */
    public function lookup(Request $request): JsonResponse
    {
        $branch = $this->branches->current()->id;
        $q = trim((string) $request->query('q', ''));
        $kits = Kit::at($branch)->when($q !== '', fn ($x) => $x->search($q))->orderBy('name')->limit(8)->get();

        return response()->json(['kits' => $this->kits->cards($kits, $branch, $this->customer($request))]);
    }

    /** One kit as it would be sold now, with what the seller chose so far. */
    public function workOut(Request $request, Kit $kit): JsonResponse
    {
        $data = $request->validate(['level' => ['nullable', 'in:good,better,best'], 'qty' => ['nullable', 'numeric', 'gt:0', 'max:999'], 'picks' => ['nullable', 'array'],
            'picks.*.part_id' => ['nullable', 'integer'], 'picks.*.off' => ['nullable', 'boolean'], 'customer_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer']]);
        $branch = $this->branches->current()->id;
        if (! empty($data['branch_id']) && $this->branches->choices()->contains('id', (int) $data['branch_id'])) { // a job of another branch
            $branch = (int) $data['branch_id'];
        }
        $args = [$branch, $this->customer($request)];
        $qty = (float) ($data['qty'] ?? 1);

        return response()->json(['kit' => $this->kits->workOut($kit, ...$args, level: $data['level'] ?? 'good', qty: $qty, picks: $data['picks'] ?? []),
            'levels' => $this->kits->levels($kit, ...$args, qty: $qty, picks: $data['picks'] ?? [])]);
    }

    /** *Build it for me*. */
    public function suggest(Request $request): JsonResponse
    {
        $data = $request->validate(['template' => ['required', Rule::in(array_keys(config('kits.templates')))], 'make_id' => ['required', 'exists:vehicle_makes,id'],
            'model_id' => ['nullable', 'exists:vehicle_models,id'], 'year' => ['nullable', 'integer', 'min:1950', 'max:2100']]);

        return response()->json(['lines' => $this->kits->suggestFor($data['template'], $this->branches->current()->id, (int) $data['make_id'],
            isset($data['model_id']) ? (int) $data['model_id'] : null, null, isset($data['year']) ? (int) $data['year'] : null)]);
    }

    private function customer(Request $request): ?Customer
    {
        return $request->integer('customer_id') ? Customer::find($request->integer('customer_id')) : null;
    }

    private function check(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(Kit::KINDS))], 'branch_id' => ['nullable', 'exists:branches,id'],
            'pricing' => ['required', Rule::in(array_keys(Kit::PRICING))], 'less_pct' => ['nullable', 'required_if:pricing,less_pct', 'numeric', 'min:0', 'max:90'], 'has_levels' => ['boolean'],
            'price_good' => ['nullable', 'required_if:pricing,one_price', 'numeric', 'gt:0', 'max:99999999'], 'price_better' => ['nullable', 'numeric', 'gt:0', 'max:99999999'], 'price_best' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'service_km' => ['nullable', 'integer', 'min:1', 'max:500000'], 'service_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'box_part_id' => ['nullable', 'exists:parts,id'], 'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:60'], 'lines.*.type' => ['required', 'in:part,choose,labour,note'],
            'lines.*.part_id' => ['nullable', 'required_if:lines.*.type,part', 'exists:parts,id'], 'lines.*.category_id' => ['nullable', 'required_if:lines.*.type,choose', 'exists:part_categories,id'],
            'lines.*.find_words' => ['nullable', 'string', 'max:100'], 'lines.*.labour_code_id' => ['nullable', 'exists:labour_codes,id'],
            'lines.*.description' => ['nullable', 'required_if:lines.*.type,note', 'string', 'max:255'], 'lines.*.qty' => ['nullable', 'required_unless:lines.*.type,note', 'numeric', 'gt:0', 'max:99999'],
            'lines.*.may_swap' => ['boolean'], 'lines.*.better_id' => ['nullable', 'exists:parts,id'], 'lines.*.best_id' => ['nullable', 'exists:parts,id'],
            'fitments' => ['nullable', 'array', 'max:60'], 'fitments.*.make_id' => ['required', 'exists:vehicle_makes,id'], 'fitments.*.model_id' => ['nullable', 'exists:vehicle_models,id'],
            'fitments.*.variant_id' => ['nullable', 'exists:vehicle_variants,id'], 'fitments.*.year_from' => ['nullable', 'integer', 'min:1950', 'max:2100'], 'fitments.*.year_to' => ['nullable', 'integer', 'min:1950', 'max:2100'],
        ], [
            'lines.required' => 'Add at least one part.', 'lines.*.part_id.required_if' => 'Choose the part, or remove the line.', 'lines.*.category_id.required_if' => 'Choose the type of part.',
            'lines.*.description.required_if' => 'Type the note, or remove the line.', 'lines.*.qty.required_unless' => 'Type how many.', 'price_good.required_if' => 'Type the price of the kit.', 'less_pct.required_if' => 'Type the percentage.',
        ]);
        if (! collect($data['lines'])->contains(fn ($l) => in_array($l['type'], ['part', 'choose'], true))) {
            throw ValidationException::withMessages(['lines' => 'A kit needs at least one part.']);
        }

        return $data;
    }

    private function save(Kit $kit, array $data, NumberSequenceService $numbers): Kit
    {
        return DB::transaction(function () use ($kit, $data, $numbers) {
            $kit->fill(array_intersect_key($data, array_flip(['name', 'kind', 'branch_id', 'pricing', 'has_levels', 'price_good', 'price_better', 'price_best', 'service_km', 'service_months', 'box_part_id', 'notes'])));
            $kit->less_pct = $data['less_pct'] ?? 0;
            $kit->code ??= $numbers->next('kit', $this->branches->current()->id);
            $kit->save();
            // Documents keep what was sold themselves, so the list can simply be written again.
            $kit->lines()->delete();
            foreach (array_values($data['lines']) as $i => $l) {
                $of = fn (string $type, string $key) => $l['type'] === $type ? ($l[$key] ?? null) : null;
                $line = $kit->lines()->create(['sort_order' => $i, 'type' => $l['type'], 'part_id' => $of('part', 'part_id'), 'category_id' => $of('choose', 'category_id'), 'find_words' => $of('choose', 'find_words'),
                    'labour_code_id' => $of('labour', 'labour_code_id'), 'description' => $l['type'] === 'part' ? null : ($l['description'] ?? null), 'qty' => $l['qty'] ?? 1, 'may_swap' => $l['type'] === 'part' && ($l['may_swap'] ?? false)]);
                foreach (['better', 'best'] as $level) {
                    if ($kit->has_levels && $l['type'] === 'part' && ! empty($l["{$level}_id"])) {
                        $line->options()->create(['level' => $level, 'part_id' => $l["{$level}_id"]]);
                    }
                }
            }
            $kit->fitments()->delete();
            foreach ($data['fitments'] ?? [] as $f) {
                $kit->fitments()->create($f);
            }

            return $kit;
        });
    }
}
