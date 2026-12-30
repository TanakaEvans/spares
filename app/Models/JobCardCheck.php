<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCardCheck extends Model
{
    protected $fillable = ['job_card_id', 'in_answers', 'fuel', 'marks', 'remarks', 'signature_path', 'signed_by', 'in_by', 'in_at', 'out_answers', 'out_by', 'out_at', 'collected_by', 'returned', 'collected_at'];

    protected $casts = ['in_answers' => 'array', 'marks' => 'array', 'out_answers' => 'array', 'fuel' => 'integer', 'in_at' => 'datetime', 'out_at' => 'datetime', 'collected_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saved(function (self $c) {
            foreach (['in_at' => 'Car checked in', 'out_at' => 'Final check done', 'collected_at' => "Car handed over to {$c->collected_by}"] as $field => $say) {
                if ($c->{$field} && ($c->wasRecentlyCreated || $c->wasChanged($field))) {
                    JobCardEvent::note($c->job_card_id, 'check', $say);
                }
            }
        });
    }

    public const FUEL = ['Empty', 'A quarter', 'Half', 'Three quarters', 'Full'];

    public const MARKS = ['scratch' => 'Scratch', 'dent' => 'Dent', 'broken' => 'Broken'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function outBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'out_by');
    }
}
