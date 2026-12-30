<?php

namespace App\Services;

use App\Models\Part;
use App\Models\PartCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** The VAT type and HS code of a part: its own, or else that of its part type, or of the part type above that. */
class PartTax
{
    /** Zero and exempt both carry no VAT, but a tax office counts them apart. */
    public const TYPES = ['standard' => 'Normal VAT', 'zero' => 'Zero-rated (0%)', 'exempt' => 'Exempt from VAT'];

    public static function rules(): array
    {
        return ['vat_type' => ['nullable', Rule::in(array_keys(self::TYPES))], 'hs_code' => ['nullable', 'regex:/^(\d{4}|\d{8})$/']];
    }

    public const MESSAGES = ['hs_code.regex' => 'An HS code has 4 or 8 digits, without dots.'];

    public function typeOf(?int $partId): string
    {
        return $partId ? $this->many([$partId])[$partId]['vat_type'] ?? 'standard' : 'standard';
    }

    /** What of the normal rate counts for this type. */
    public function rate(string $type, float $normal): float
    {
        return $type === 'standard' ? $normal : 0.0;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{vat_type:string, hs_code:?string}>
     */
    public function many(array $ids): array
    {
        $parts = Part::withTrashed()->whereIn('id', array_unique($ids))->get(['id', 'category_id', 'vat_type', 'hs_code']);
        $types = [];
        $next = $parts->pluck('category_id')->filter()->unique();
        while ($next->isNotEmpty()) {
            $found = PartCategory::whereIn('id', $next)->get(['id', 'parent_id', 'vat_type', 'hs_code'])->keyBy('id');
            $types += $found->all();
            $next = $found->pluck('parent_id')->filter()->unique()->reject(fn ($id) => isset($types[$id]));
        }

        return $parts->mapWithKeys(fn (Part $p) => [$p->id => ['vat_type' => $p->vat_type ?? $this->above($types, $p->category_id, 'vat_type') ?? 'standard',
            'hs_code' => $p->hs_code ?? $this->above($types, $p->category_id, 'hs_code')]])->all();
    }

    /** Parts that have no HS code, not from their part type either. */
    public function withoutCode(): Builder
    {
        $types = PartCategory::get(['id', 'parent_id', 'vat_type', 'hs_code'])->keyBy('id')->all();
        $without = array_keys(array_filter($types, fn ($t) => $this->above($types, $t->id, 'hs_code') === null));

        return Part::query()->whereNull('hs_code')->where(fn ($q) => $q->whereIn('category_id', $without)->orWhereNull('category_id'));
    }

    /** @param array<int, PartCategory> $types */
    private function above(array $types, ?int $id, string $what): ?string
    {
        for ($i = 0; $id && isset($types[$id]) && $i < 6; $i++) {
            if ($types[$id]->{$what}) {
                return $types[$id]->{$what};
            }
            $id = $types[$id]->parent_id;
        }

        return null;
    }
}
