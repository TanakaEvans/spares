<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing that happened to a job, in a plain sentence. Only added to, never changed. */
class JobCardEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['job_card_id', 'user_id', 'what', 'text'];

    protected $casts = ['created_at' => 'datetime'];

    public static function note(int $job, string $what, string $text): void
    {
        self::create(['job_card_id' => $job, 'user_id' => auth()->id(), 'what' => $what, 'text' => mb_substr($text, 0, 255)]);
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
