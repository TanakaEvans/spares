<?php

namespace App\Services;

use App\Exceptions\PriceFileException;
use App\Models\ApprovedSupplier;
use App\Models\Part;
use App\Models\PartCrossReference;
use App\Models\Supplier;
use App\Models\SupplierPriceList;
use App\Models\SupplierPriceListItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The price file of a supplier: read it, lay it beside the one in use, use it (docs/modules/06-supplier-management/6.6). */
class PriceFileService
{
    public function __construct(private readonly CsvImportService $files, private readonly BankFile $amounts, private readonly PricingService $pricing, private readonly PriceHistory $history) {}

    /**
     * @param  array{supplier_part_number:int, cost_price:int, description?:?int, minimum_qty?:?int}  $map
     * @param  array{name:string, effective_date?:?string, notes?:?string, with_vat?:bool}  $about
     */
    public function load(Supplier $supplier, string $file, array $map, array $about, User $by): SupplierPriceList
    {
        [, $rows] = $this->files->parse($file, PHP_INT_MAX);
        $cell = fn (array $row, string $field) => isset($map[$field]) ? trim((string) ($row[$map[$field]] ?? '')) : '';
        $good = [];
        $skipped = 0;
        $less = ($about['with_vat'] ?? false) ? 1 + $this->pricing->vatRate() / 100 : 1;
        foreach ($rows as $row) {
            $number = mb_substr($cell($row, 'supplier_part_number'), 0, 100);
            $price = $this->amounts->amount($cell($row, 'cost_price'));
            if ($number === '' || $price === null || $price <= 0) {
                $skipped++;

                continue;
            }
            $least = $this->amounts->amount($cell($row, 'minimum_qty'));
            $good[] = ['supplier_part_number' => $number, 'cost_price' => round($price / $less, 4), 'description' => mb_substr($cell($row, 'description'), 0, 255) ?: null, 'minimum_qty' => $least > 0 ? $least : 1];
        }
        if ($good === []) {
            throw new PriceFileException('No row has both a number and a price. Did you choose the right columns?', 'map.cost_price');
        }

        $parts = $this->match($supplier, array_column($good, 'supplier_part_number'));

        return DB::transaction(function () use ($supplier, $about, $by, $good, $skipped, $parts) {
            $list = SupplierPriceList::create(['supplier_id' => $supplier->id, 'name' => $about['name'], 'effective_date' => ($about['effective_date'] ?? null) ?: today()->toDateString(),
                'notes' => $about['notes'] ?? null, 'status' => 'pending', 'imported_by' => $by->id]);
            $seen = $items = [];
            $double = $matched = 0;
            foreach ($good as $row) {
                $part = $parts[$row['supplier_part_number']] ?? null;
                $key = $part ? "p{$part}" : 'n'.mb_strtolower($row['supplier_part_number']);
                if (isset($seen[$key])) {
                    $double++;

                    continue;
                }
                $seen[$key] = true;
                $matched += $part ? 1 : 0;
                $items[] = $row + ['price_list_id' => $list->id, 'part_id' => $part, 'carried' => false, 'created_at' => now(), 'updated_at' => now()];
            }
            foreach (array_chunk($items, 500) as $some) {
                SupplierPriceListItem::insert($some);
            }
            $list->update(['matched_count' => $matched, 'unmatched_count' => count($items) - $matched, 'skipped_count' => $skipped, 'double_count' => $double]);

            return $list;
        });
    }

    /**
     * Whose number is it? In a few queries, however long the file.
     *
     * @param  list<string>  $numbers
     * @return array<string, int> number in the file => part
     */
    public function match(Supplier $supplier, array $numbers): array
    {
        $numbers = array_values(array_unique($numbers));
        $lists = SupplierPriceList::where('supplier_id', $supplier->id)->where('status', '!=', 'pending')->latest('id')->limit(1)->pluck('id');
        // The best source first; each gives number => part, exact and without spaces, dashes and capitals.
        $sources = [
            fn () => ApprovedSupplier::where('supplier_id', $supplier->id)->whereNotNull('supplier_part_number')->whereHas('part')->pluck('part_id', 'supplier_part_number'),
            fn () => SupplierPriceListItem::whereIn('price_list_id', $lists)->whereHas('part')->where('carried', false)->pluck('part_id', 'supplier_part_number'),
            fn () => Part::pluck('id', 'part_number'),
            fn () => Part::whereNotNull('oem_number')->where('oem_number', '!=', '')->pluck('id', 'oem_number'),
            fn () => PartCrossReference::whereHas('part')->pluck('part_id', 'reference_number'),
        ];
        $found = $loose = [];
        foreach ($sources as $source) {
            $all = $source();
            $exact = $near = [];
            foreach ($all as $number => $part) {
                $exact[mb_strtolower((string) $number)] = (int) $part;
                if (($bare = $this->bare((string) $number)) !== '') {
                    $near[$bare] = isset($near[$bare]) && $near[$bare] !== (int) $part ? 0 : (int) $part; // 0: fits two parts, so none
                }
            }
            foreach ($numbers as $n) {
                $found[$n] ??= $exact[mb_strtolower($n)] ?? null;
                $loose[$n] ??= $near[$this->bare($n)] ?? null;
            }
        }
        foreach ($numbers as $n) {
            $found[$n] ??= ($loose[$n] ?? null) ?: null;
        }

        return array_filter($found);
    }

    private function bare(string $number): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', $number));
    }

    /** What this file is laid beside: the one in use, or for a used file the one it took the place of. */
    public function before(SupplierPriceList $list): ?SupplierPriceList
    {
        return $list->status === 'pending'
            ? SupplierPriceList::where('supplier_id', $list->supplier_id)->where('status', 'active')->first()
            : ($list->replaces_id ? SupplierPriceList::find($list->replaces_id) : null);
    }

    /**
     * Every row with its old and new cost.
     *
     * @return Collection<int, array{kind:string, part_id:?int, number:string, text:?string, old:?float, new:?float, pct:?float}>
     */
    public function compare(SupplierPriceList $list): Collection
    {
        $before = $this->before($list);
        $old = $before ? DB::table('supplier_price_list_items')->where('price_list_id', $before->id)->whereNotNull('part_id')->get(['part_id', 'supplier_part_number', 'description', 'cost_price'])->keyBy('part_id') : collect();
        $rows = [];
        foreach (DB::table('supplier_price_list_items')->where('price_list_id', $list->id)->orderBy('id')->get() as $i) {
            $was = $i->part_id ? $old->pull($i->part_id) : null;
            $a = $was ? (float) $was->cost_price : null;
            $b = (float) $i->cost_price;
            $pct = $a > 0 ? round(($b - $a) / $a * 100, 1) : null;
            $kind = match (true) {
                (bool) $i->carried => 'gone', ! $i->part_id => 'unknown', $a === null => 'new', $b > $a + 0.00004 => 'up', $b < $a - 0.00004 => 'down', default => 'same',
            };
            $rows[] = ['kind' => $kind, 'part_id' => $i->part_id, 'number' => $i->supplier_part_number, 'text' => $i->description, 'old' => $a, 'new' => $kind === 'gone' ? null : $b, 'pct' => $kind === 'gone' ? null : $pct];
        }
        foreach ($old as $i) {
            $rows[] = ['kind' => 'gone', 'part_id' => $i->part_id, 'number' => $i->supplier_part_number, 'text' => $i->description, 'old' => (float) $i->cost_price, 'new' => null, 'pct' => null];
        }

        return collect($rows);
    }

    /** @param bool $everything the file is all they sell: what is not in it has no price any more */
    public function use(SupplierPriceList $list, bool $everything = true): SupplierPriceList
    {
        return DB::transaction(function () use ($list, $everything) {
            Supplier::whereKey($list->supplier_id)->lockForUpdate()->first(); // never two in use
            $list = SupplierPriceList::lockForUpdate()->findOrFail($list->id);
            if ($list->status !== 'pending') {
                throw new PriceFileException('These prices are already used, or newer ones took their place.');
            }
            $rows = $this->compare($list);
            $before = $this->before($list);
            $changed = $rows->whereNotNull('part_id')->map(fn ($r) => ['part_id' => $r['part_id'], 'supplier_id' => $list->supplier_id, 'old' => $r['old'], 'new' => $r['new'], 'kept' => $r['kind'] === 'gone' && ! $everything]);
            if (! $everything && $before) {
                $gone = $rows->where('kind', 'gone')->pluck('part_id');
                foreach ($gone->chunk(500) as $some) {
                    $before->items()->whereIn('part_id', $some)->get()->each(fn ($i) => $i->replicate()->fill(['price_list_id' => $list->id, 'carried' => true])->save());
                }
            }
            $this->history->write($changed->reject(fn ($r) => $r['kept'])->map(fn ($r) => array_diff_key($r, ['kept' => 1]))->values()->all(), 'cost');
            SupplierPriceList::where('supplier_id', $list->supplier_id)->where('status', 'active')->update(['status' => 'superseded']);
            $list->update(['status' => 'active', 'replaces_id' => $before?->id, 'used_at' => now()]);

            return $list;
        });
    }

    public function throwAway(SupplierPriceList $list): void
    {
        if ($list->status !== 'pending') {
            throw new PriceFileException('These prices were used, so they stay to look back at.');
        }
        $list->delete();
    }
}
