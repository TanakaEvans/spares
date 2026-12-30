<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalReceipt;
use Illuminate\Database\Eloquent\Model;

/** A sale or a return in words every country understands. All amounts include VAT and are positive, also for a return. */
final readonly class FiscalSale
{
    /**
     * @param  list<array{name:string, hs?:?string, qty:float|string, total:float|string, vat:float|int|null}>  $lines  vat: null = exempt
     * @param  list<array{type:string, amount:float|string}>  $payments  type: Cash, Card, MobileWallet, Coupon, Credit, BankTransfer, Other
     * @param  array{name?:?string, tin?:?string, vat?:?string}|null  $buyer
     */
    public function __construct(
        public string $invoiceNo,
        public string $currency,
        public array $lines,
        public array $payments,
        public ?array $buyer = null,
        public ?FiscalReceipt $original = null, // set: this is a return of it
        public ?string $note = null,
        public bool $a4 = false,
        public ?Model $document = null,
    ) {}

    public function isReturn(): bool
    {
        return $this->original !== null;
    }
}
