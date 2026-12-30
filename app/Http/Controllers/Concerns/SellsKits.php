<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Customer;
use App\Models\Kit;
use App\Services\ExchangeDepositService;
use App\Services\KitService;

/** Kits and exchange deposits on the documents that sell parts: till, quote, customer order. */
trait SellsKits
{
    protected function kitRules(): array
    {
        return [
            'kits' => ['nullable', 'array', 'max:20'],
            'kits.*.kit_id' => ['required', 'exists:kits,id'],
            'kits.*.level' => ['nullable', 'in:good,better,best'],
            'kits.*.qty' => ['required', 'numeric', 'gt:0', 'max:999'],
            'kits.*.old_unit_in' => ['nullable', 'boolean'],
            'kits.*.picks' => ['nullable', 'array'],
            'kits.*.picks.*.part_id' => ['nullable', 'integer'],
            'kits.*.picks.*.off' => ['nullable', 'boolean'],
        ];
    }

    /** The kits of this request as document lines, each group with its own reference. */
    protected function kitLines(array $data, int $branchId, ?Customer $customer): array
    {
        $lines = [];
        foreach (array_values($data['kits'] ?? []) as $i => $row) {
            $made = app(KitService::class)->explode(Kit::where('is_active', true)->findOrFail($row['kit_id']), $branchId, $customer, 'k'.($i + 1),
                $row['level'] ?? 'good', (float) $row['qty'], $row['picks'] ?? []);
            array_push($lines, ...array_map(fn ($l) => $l + ['old_unit_in' => (bool) ($row['old_unit_in'] ?? false)], $made));
        }

        return $lines;
    }

    protected function withDeposits(array $lines): array
    {
        return app(ExchangeDepositService::class)->onLines($lines);
    }
}
