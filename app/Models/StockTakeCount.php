<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person counted one part on one shelf. */
class StockTakeCount extends Model
{
    protected $fillable = ['line_id', 'shelf', 'qty', 'on_hand', 'user_id', 'key'];

    protected $casts = ['qty' => 'decimal:2', 'on_hand' => 'decimal:2'];

    public function line(): BelongsTo
    {
        return $this->belongsTo(StockTakeLine::class, 'line_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function row(): array
    {
        return ['id' => $this->id, 'shelf' => $this->shelf, 'qty' => (float) $this->qty, 'by' => $this->user?->name, 'user_id' => $this->user_id, 'at' => $this->created_at->toIso8601String()];
    }
}
