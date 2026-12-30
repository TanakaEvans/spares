<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\NumberSequence;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NumberSequenceService
{
    /**
     * Generate the next number for a document type, gaplessly, safe under concurrency.
     * MUST be called inside the same DB transaction as the document insert —
     * if the insert rolls back, the number is released with it.
     *
     * Resolution: the sequence of the branch, else of its company, else the general one.
     */
    public function next(string $type, Branch|int|null $branch = null): string
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return DB::transaction(function () use ($type, $branchId) {
            $sequence = $this->find($type, $branchId, true);

            if ($sequence === null) {
                throw new InvalidArgumentException("No number sequence configured for [{$type}].");
            }

            $this->applyResetIfDue($sequence);

            $number = $sequence->next_number;
            $sequence->update(['next_number' => $number + 1]);

            return $this->format($sequence, $number);
        });
    }

    /**
     * Preview the next number without consuming it (for display on create screens).
     */
    public function peek(string $type, Branch|int|null $branch = null): string
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        $sequence = $this->find($type, $branchId);

        if ($sequence === null) {
            throw new InvalidArgumentException("No number sequence configured for [{$type}].");
        }

        $number = $this->isResetDue($sequence) ? 1 : $sequence->next_number;

        return $this->format($sequence, $number);
    }

    private function find(string $type, ?int $branchId, bool $lock = false): ?NumberSequence
    {
        $rows = NumberSequence::where('type', $type)->where(fn ($q) => $q->where(fn ($x) => $x->whereNull('branch_id')->whereNull('company_id'))
            ->when($branchId, fn ($x) => $x->orWhere('branch_id', $branchId)->orWhere(fn ($c) => $c->whereNull('branch_id')->where('company_id', app(Companies::class)->idOf($branchId)))))->get();
        $found = $rows->first(fn ($r) => $r->branch_id !== null) ?? $rows->first(fn ($r) => $r->company_id !== null) ?? $rows->first();

        return $lock && $found ? NumberSequence::whereKey($found->id)->lockForUpdate()->first() : $found; // only the one in use is held
    }

    private function format(NumberSequence $sequence, int $number): string
    {
        $parts = [$sequence->prefix];

        if ($sequence->include_date) {
            $parts[] = now()->format($sequence->date_format);
        }

        $parts[] = str_pad((string) $number, $sequence->padding, '0', STR_PAD_LEFT);

        return implode('-', $parts);
    }

    private function applyResetIfDue(NumberSequence $sequence): void
    {
        if ($this->isResetDue($sequence)) {
            $sequence->update([
                'next_number' => 1,
                'last_reset_at' => now()->toDateString(),
            ]);
            $sequence->refresh();
        }
    }

    private function isResetDue(NumberSequence $sequence): bool
    {
        if ($sequence->reset_frequency === 'never') {
            return false;
        }

        $last = $sequence->last_reset_at;

        return match ($sequence->reset_frequency) {
            'yearly' => $last === null || ! $last->isSameYear(Carbon::today()),
            'monthly' => $last === null || ! $last->isSameMonth(Carbon::today()),
            default => false,
        };
    }
}
