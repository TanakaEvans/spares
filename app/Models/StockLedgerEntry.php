<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockLedgerEntry extends Model
{
    use BelongsToBranch;

    protected $table = 'stock_ledger';

    protected $fillable = [
        'part_id', 'branch_id', 'transaction_type', 'qty', 'unit_cost',
        'running_balance', 'reference_type', 'reference_id', 'notes', 'user_id',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'running_balance' => 'decimal:2',
    ];

    /** The history of stock is written once. A mistake is put right with a new movement. */
    protected static function booted(): void
    {
        $no = fn () => throw new LogicException('A stock movement cannot be changed or removed. Post a new one.');
        static::updating($no);
        static::deleting($no);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
