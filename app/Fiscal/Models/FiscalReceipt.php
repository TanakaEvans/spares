<?php

namespace App\Fiscal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** What was signed and printed. It never changes; only the tax office's answer is added. */
class FiscalReceipt extends Model
{
    private const ANSWER = ['sent_at', 'answer_no', 'answer', 'updated_at'];

    protected $guarded = ['id'];

    protected $casts = ['message' => 'array', 'answer' => 'array', 'sealed_at' => 'datetime', 'sent_at' => 'datetime', 'total' => 'decimal:2', 'global_no' => 'integer', 'counter' => 'integer'];

    protected static function booted(): void
    {
        static::updating(function (self $r) {
            if (array_diff(array_keys($r->getDirty()), self::ANSWER)) {
                throw new LogicException('A sealed receipt is never changed. Make a credit note.');
            }
        });
        static::deleting(fn () => throw new LogicException('A sealed receipt is never deleted.'));
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(FiscalDevice::class, 'fiscal_device_id');
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(FiscalDay::class, 'fiscal_day_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_id');
    }

    public function document(): MorphTo
    {
        return $this->morphTo();
    }
}
