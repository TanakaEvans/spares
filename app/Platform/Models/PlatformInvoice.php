<?php

namespace App\Platform\Models;

class PlatformInvoice extends PlatformModel
{
    protected $table = 'platform_invoices';

    protected $casts = ['issued_on' => 'immutable_date', 'due_on' => 'immutable_date', 'period_from' => 'immutable_date', 'period_to' => 'immutable_date', 'seller' => 'array', 'buyer' => 'array', 'lines' => 'array', 'sent' => 'array', 'subtotal' => 'float', 'vat_rate' => 'float', 'vat' => 'float', 'total' => 'float', 'paid' => 'float'];

    public function owing(): float
    {
        return $this->status === 'open' ? round($this->total - $this->paid, 2) : 0.0;
    }
}
