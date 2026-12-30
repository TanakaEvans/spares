<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Layby extends Model
{
    use BelongsToBranch;

    /** Eloquent would pluralise this to "laybies"; the migration names it "laybys". */
    protected $table = 'laybys';

    protected $fillable = ['layby_number', 'customer_id', 'branch_id', 'document_id', 'invoice_id', 'total', 'deposit_paid', 'in_books', 'kept_amount', 'status', 'ended_on', 'notes'];

    protected $casts = ['total' => 'decimal:2', 'deposit_paid' => 'decimal:2', 'kept_amount' => 'decimal:2', 'in_books' => 'boolean', 'ended_on' => 'date'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The goods at the agreed prices; empty on a lay-by made before goods were kept on it. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'document_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LaybyPayment::class);
    }

    public function balance(): float
    {
        return round((float) $this->total - (float) $this->deposit_paid, 2);
    }

    /** Paid up, and the goods are still here. */
    public function isReady(): bool
    {
        return $this->status === 'active' && $this->document_id !== null && $this->balance() <= 0;
    }
}
