<?php

namespace App\Connections;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\SalesDocumentLine;

/**
 * How our records look to other systems, in the API and in messages. Version 1: fields may be added,
 * never renamed, changed or taken away. Amounts are text with two decimals. Cost is never in it.
 */
class Shapes
{
    public static function money(float|string|null $n): ?string
    {
        return $n === null ? null : number_format((float) $n, 2, '.', '');
    }

    public static function part(Part $p): array
    {
        return ['id' => $p->id, 'number' => $p->part_number, 'description' => $p->description, 'oem_number' => $p->oem_number, 'barcode' => $p->barcode_ean ?? $p->barcode_code128, 'category' => $p->category?->name, 'brand' => $p->brand?->name,
            'unit' => $p->unit?->name, 'weight_kg' => $p->weight_kg === null ? null : (string) $p->weight_kg, 'active' => $p->is_active && ! $p->is_discontinued, 'updated_at' => $p->updated_at?->toIso8601String()];
    }

    public static function customer(Customer $c): array
    {
        return ['id' => $c->id, 'number' => $c->customer_number, 'type' => $c->type, 'name' => $c->name, 'trading_name' => $c->trading_name, 'vat_number' => $c->vat_number, 'tax_number' => $c->tin, 'email' => $c->email, 'phone' => $c->phone, 'address' => $c->address, 'city' => $c->city,
            'payment_terms_days' => (int) $c->payment_terms_days, 'credit_limit' => self::money($c->credit_limit), 'on_hold' => (bool) $c->on_hold, 'active' => (bool) $c->is_active, 'updated_at' => $c->updated_at?->toIso8601String()];
    }

    /** An order, an invoice or a return. */
    public static function document(SalesDocument $d): array
    {
        $d->loadMissing('lines.part:id,part_number', 'customer:id,customer_number,name', 'branch:id,code');

        return ['id' => $d->id, 'number' => $d->document_number, 'type' => $d->document_type, 'status' => $d->status, 'date' => $d->document_date->toDateString(), 'branch' => $d->branch?->code, 'customer' => ['id' => $d->customer_id, 'number' => $d->customer?->customer_number, 'name' => $d->customer?->name],
            'order_number' => $d->order_number, 'from_id' => $d->parent_id, 'before_vat' => self::money($d->subtotal_excl), 'vat' => self::money($d->vat_amount), 'total' => self::money($d->total_incl), 'created_at' => $d->created_at?->toIso8601String(),
            'lines' => $d->lines->map(fn (SalesDocumentLine $l) => ['part_id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->description, 'quantity' => (string) $l->qty, 'price_before_vat' => self::money($l->unit_price), 'discount_percent' => (string) $l->discount_pct,
                'vat_percent' => (string) $l->vat_rate, 'before_vat' => self::money($l->line_total_excl), 'vat' => self::money($l->vat_amount)])->values()->all()];
    }

    public static function payment(CustomerReceipt $r): array
    {
        $r->loadMissing('customer:id,customer_number,name', 'branch:id,code', 'allocations');

        return ['id' => $r->id, 'number' => $r->receipt_number, 'date' => $r->receipt_date->toDateString(), 'branch' => $r->branch?->code, 'customer' => ['id' => $r->customer_id, 'number' => $r->customer?->customer_number, 'name' => $r->customer?->name], 'method' => $r->method, 'amount' => self::money($r->amount), 'reference' => $r->reference,
            'invoices' => $r->allocations->map(fn ($a) => ['invoice_id' => $a->document_id, 'amount' => self::money($a->amount)])->values()->all(), 'created_at' => $r->created_at?->toIso8601String()];
    }

    public static function job(JobCard $j): array
    {
        $j->loadMissing('customer:id,customer_number,name', 'vehicle', 'branch:id,code');

        return ['id' => $j->id, 'number' => $j->job_number, 'status' => $j->status, 'branch' => $j->branch?->code, 'customer' => ['id' => $j->customer_id, 'number' => $j->customer?->customer_number, 'name' => $j->customer?->name], 'registration' => $j->vehicle?->registration, 'completed_at' => $j->completed_at?->toIso8601String()];
    }
}
