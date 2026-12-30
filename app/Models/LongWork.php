<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Work that takes too long to wait for, done by the queue worker (App\Services\Background). */
class LongWork extends Model
{
    /** A program that is still busy writes how far it is; silent for so many minutes means that it stopped. */
    public const SILENT_MINUTES = 15;

    protected $fillable = ['title', 'user_id', 'route', 'asked', 'status', 'words', 'link', 'file', 'file_name', 'started_at', 'finished_at'];

    protected $casts = ['asked' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeMine(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function folder(): string
    {
        return storage_path('app/private/long-work');
    }

    /** Beside the database, because what is written inside an open transaction nobody else can read. @return array{done:int,of:int} */
    public function progress(): array
    {
        $now = json_decode((string) @file_get_contents($this->folder()."/{$this->id}.json"), true);

        return ['done' => (int) ($now['done'] ?? 0), 'of' => (int) ($now['of'] ?? 0)];
    }

    public function stopped(): bool
    {
        if ($this->status !== 'busy') {
            return false;
        }
        clearstatcache();
        $last = max((int) @filemtime($this->folder()."/{$this->id}.json"), $this->started_at?->getTimestamp() ?? 0);

        return $last < now()->subMinutes(self::SILENT_MINUTES)->getTimestamp();
    }
}
