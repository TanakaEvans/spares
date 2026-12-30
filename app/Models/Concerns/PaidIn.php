<?php

namespace App\Models\Concerns;

use App\Models\Currency;
use App\Models\PayWay;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that came in or went out: the way to pay, and its own currency when that is not the one of the books. */
trait PaidIn
{
    public function way(): BelongsTo
    {
        return $this->belongsTo(PayWay::class, 'pay_way_id');
    }

    /** What a person calls it: EcoCash, Cash ZiG, Card. */
    public function says(): string
    {
        return $this->way?->name ?? ['cash' => 'Cash', 'card' => 'Card', 'eft' => 'EFT', 'account' => 'On account', 'order_deposit' => 'Deposit paid before', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque'][$this->method] ?? ucfirst((string) $this->method);
    }

    /** The sign of the money it was paid in; null = the currency of the books. */
    public function symbol(): ?string
    {
        return $this->currency ? (Currency::where('code', $this->currency)->value('symbol') ?? $this->currency) : null;
    }

    /** @return array{name:string, symbol:?string, amount_fc:?float, rate:float} */
    public function paidIn(): array
    {
        return ['name' => $this->says(), 'symbol' => $this->symbol(), 'amount_fc' => $this->amount_fc === null ? null : (float) $this->amount_fc, 'rate' => (float) $this->exchange_rate];
    }
}
