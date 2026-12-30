<?php

namespace App\Services;

use App\Exceptions\LimitReachedException;
use App\Models\Branch;
use App\Models\User;

/** Limits of the plan. They stop the next branch or person, never a sale. */
class LimitService
{
    public function __construct(private readonly EntitlementService $plan) {}

    public function used(string $what): int
    {
        return $what === 'branches' ? Branch::where('status', 'active')->count() : User::where('status', 'active')->where('is_support', false)->count();
    }

    /** @throws LimitReachedException when there is no room for one more */
    public function assertRoom(string $what): void
    {
        $limit = $this->plan->limit($what);
        if ($limit !== null && $this->used($what) >= $limit) {
            throw new LimitReachedException($what, $limit);
        }
    }

    /** @return list<array{what:string,used:int,limit:int}> what is at 80 % or more */
    public function nearly(): array
    {
        return collect(['branches', 'users'])->map(fn ($w) => ['what' => $w, 'used' => $this->used($w), 'limit' => $this->plan->limit($w)])
            ->filter(fn ($l) => $l['limit'] > 1 && $l['used'] >= 0.8 * $l['limit'])->values()->all();
    }
}
