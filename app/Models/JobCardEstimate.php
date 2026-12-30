<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What the work will cost, before it is done. Its lines are ordinary job lines that are not approved yet. */
class JobCardEstimate extends Model
{
    public const OPEN = ['draft', 'sent'];

    protected $fillable = ['job_card_id', 'number', 'kind', 'status', 'total_incl', 'approved_incl', 'sent_at', 'sent_via', 'decided_at', 'decided_via', 'decided_by_name', 'recorded_by', 'revision'];

    protected static function booted(): void
    {
        static::updated(function (self $e) {
            if ($e->wasChanged('status') && $e->status !== 'draft') {
                JobCardEvent::note($e->job_card_id, 'quotation', "Quotation {$e->called()} ".match ($e->status) {
                    'sent' => 'sent to the customer', 'approved' => "approved by {$e->decided_by_name}", 'part_approved' => "approved in part by {$e->decided_by_name}", default => 'declined',
                });
            }
        });
    }

    /** The number with its revision: what the customer said yes to. */
    public function called(): string
    {
        return $this->number.($this->revision > 1 ? " rev {$this->revision}" : '');
    }

    protected $casts = ['total_incl' => 'decimal:2', 'approved_incl' => 'decimal:2', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function labours(): HasMany
    {
        return $this->hasMany(JobCardLabour::class, 'estimate_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(JobCardPart::class, 'estimate_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
