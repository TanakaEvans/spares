<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentPromise extends Model
{
    protected $fillable = ['customer_id', 'branch_id', 'amount', 'promised_for', 'status', 'after_receipt_id', 'taken_by', 'note'];

    protected $casts = ['amount' => 'decimal:2', 'promised_for' => 'date'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
