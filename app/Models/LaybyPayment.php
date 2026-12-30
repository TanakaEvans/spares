<?php

namespace App\Models;

use App\Models\Concerns\PaidIn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaybyPayment extends Model
{
    use PaidIn;

    protected $fillable = ['layby_id', 'amount', 'method', 'paid_on', 'reference', 'pay_way_id', 'currency', 'exchange_rate', 'amount_fc', 'rounding', 'gl_journal_id', 'received_by', 'given_back', 'given_back_on'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date', 'exchange_rate' => 'decimal:6', 'amount_fc' => 'decimal:2', 'rounding' => 'decimal:2', 'given_back' => 'decimal:2', 'given_back_on' => 'date'];

    public function layby(): BelongsTo
    {
        return $this->belongsTo(Layby::class);
    }
}
