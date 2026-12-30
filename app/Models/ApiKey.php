<?php

namespace App\Models;

use App\Services\BranchContext;
use App\Services\Companies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** The key of one other program (10.16). Only its hash is kept. */
class ApiKey extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['hash'];

    protected $casts = ['scopes' => 'array', 'branch_ids' => 'array', 'last_day' => 'date', 'last_used_at' => 'datetime', 'stopped_at' => 'datetime', 'per_minute' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return array{0:self,1:string} the key and its text, which nobody can see again */
    public static function make(array $data): array
    {
        $text = 'sp_'.Str::random(48);

        return [self::create($data + ['starts_with' => substr($text, 0, 9), 'hash' => hash('sha256', $text)]), $text];
    }

    public function works(): bool
    {
        return ! $this->stopped_at && (! $this->last_day || $this->last_day->gte(today())) && $this->user?->status === 'active';
    }

    public function may(string $scope): bool
    {
        return in_array($scope, $this->scopes, true) && $this->user->mayUse(config('connections.scopes')[$scope][1]);
    }

    /** @return list<int> the open branches it may use */
    public function branches(): array
    {
        $ids = Branch::where('status', 'active')->orderByDesc('is_main_branch')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $company = $this->company_id ? app(Companies::class)->branches($this->company_id) : $ids;

        return array_values(array_intersect($ids, $company, $this->branch_ids ?: $ids, app(BranchContext::class)->reachableBy($this->user) ?? $ids));
    }
}
