<?php

namespace App\Services;

use App\Exceptions\KitException;
use App\Models\Kit;
use App\Models\StockLevel;
use Illuminate\Support\Facades\DB;

/** Packs kits into boxes that stand on the shelf, and opens them again. What the stock is worth does not change. */
class KitAssemblyService
{
    public function __construct(private readonly StockLedgerService $stock) {}

    public function pack(Kit $kit, int $branchId, int $boxes, ?int $userId): void
    {
        $need = $this->need($kit, $boxes);
        DB::transaction(function () use ($kit, $branchId, $boxes, $need, $userId) {
            $worth = 0.0;
            foreach ($need as $partId => $qty) {
                $entry = $this->stock->post($partId, $branchId, 'ASSEMBLY_OUT', $qty, null, Kit::class, $kit->id, "Packed into {$boxes} x {$kit->name}", $userId);
                $worth += $qty * (float) $entry->unit_cost;
            }
            $this->stock->post($kit->box_part_id, $branchId, 'ASSEMBLY_IN', $boxes, $worth / $boxes, Kit::class, $kit->id, "Packed {$kit->name}", $userId);
        });
    }

    /** The box's cost goes back to its parts in proportion to what they cost now. */
    public function unpack(Kit $kit, int $branchId, int $boxes, ?int $userId): void
    {
        $need = $this->need($kit, $boxes);
        DB::transaction(function () use ($kit, $branchId, $boxes, $need, $userId) {
            $worth = $boxes * (float) $this->stock->post($kit->box_part_id, $branchId, 'ASSEMBLY_OUT', $boxes, null, Kit::class, $kit->id, "Opened {$kit->name}", $userId)->unit_cost;
            $costs = StockLevel::where('branch_id', $branchId)->whereIn('part_id', array_keys($need))->pluck('average_cost', 'part_id');
            $now = array_sum(array_map(fn ($id) => $need[$id] * (float) ($costs[$id] ?? 0), array_keys($need)));
            $all = array_sum($need);
            foreach ($need as $partId => $qty) {
                $share = $now > 0 ? $worth * $qty * (float) ($costs[$partId] ?? 0) / $now : $worth * $qty / $all;
                $this->stock->post($partId, $branchId, 'ASSEMBLY_IN', $qty, $share / $qty, Kit::class, $kit->id, "From {$boxes} x {$kit->name}", $userId);
            }
        });
    }

    /** @return array<int, float> part => quantity */
    private function need(Kit $kit, int $boxes): array
    {
        if (! $kit->box_part_id) {
            throw new KitException('Choose first which part number the packed box is sold under.');
        }
        if ($boxes < 1) {
            throw new KitException('Pack at least one box.');
        }
        if ($kit->lines->contains('type', 'choose')) {
            throw new KitException('This kit has a part that is chosen at the sale, so it cannot be packed in advance.');
        }
        $need = [];
        foreach ($kit->lines->where('type', 'part') as $line) {
            $need[$line->part_id] = ($need[$line->part_id] ?? 0) + (float) $line->qty * $boxes;
        }
        if ($need === [] || isset($need[$kit->box_part_id])) {
            throw new KitException('A box must hold other parts than itself.');
        }

        return $need;
    }
}
