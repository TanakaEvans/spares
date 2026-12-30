<?php

namespace App\Models;

use App\Models\Concerns\PaidIn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesPayment extends Model
{
    use PaidIn;

    protected $fillable = [
        'document_id', 'method', 'settled', 'amount', 'tendered', 'change_given', 'reference', 'received_by',
        'pay_way_id', 'currency', 'exchange_rate', 'amount_fc', 'change_in_base', 'rounding',
    ];

    protected $casts = ['amount' => 'decimal:2', 'tendered' => 'decimal:2', 'change_given' => 'decimal:2', 'amount_fc' => 'decimal:2', 'rounding' => 'decimal:2', 'change_in_base' => 'boolean'];

    /** @return array{amount:float, symbol:?string}|null */
    public function change(): ?array
    {
        return (float) $this->change_given > 0 ? ['amount' => (float) $this->change_given, 'symbol' => $this->change_in_base ? null : $this->symbol()] : null;
    }

    /** For a page: what was paid, in which money, and what went back. */
    public function forPage(): array
    {
        return ['method' => $this->method] + $this->paidIn() + ['amount' => (float) $this->amount, 'tendered' => $this->tendered !== null ? (float) $this->tendered : null, 'change_given' => (float) $this->change_given, 'reference' => $this->reference,
            'change' => $this->change(), 'rounding' => (float) $this->rounding];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'document_id');
    }
}
