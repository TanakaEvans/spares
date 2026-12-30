<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Invoices on account that are not paid up: the one place that knows which they are.
 *
 * An account payment whose invoice is paid up is marked `settled`, so years of paid invoices are never read
 * again. The mark only leaves work out; what is owing is always worked out from the amounts themselves.
 * ArReceiptService marks, and every night speed:work compares all marks with the amounts.
 */
class OpenInvoices
{
    private const NOTHING = 0.005;

    /** Columns d.* of the invoice, and o.owing. */
    public static function query(int|array|null $branch = null, ?int $customer = null): Builder
    {
        $paid = '(SELECT COALESCE(SUM(a.amount), 0) FROM receipt_allocations a WHERE a.document_id = p.document_id)';
        $owing = DB::table('sales_payments as p')->where('p.method', 'account')->where('p.settled', false)
            ->when($customer, fn ($q) => $q->whereIn('p.document_id', DB::table('sales_documents')->where('customer_id', $customer)->where('document_type', 'invoice')->select('id')))
            ->groupBy('p.document_id')->selectRaw("p.document_id, SUM(p.amount) as charge, {$paid} as paid");

        return DB::query()->fromSub($owing, 'o')->join('sales_documents as d', 'd.id', '=', 'o.document_id')
            ->where('d.document_type', 'invoice')->where('d.status', 'posted')
            ->whereRaw('o.charge - o.paid > '.self::NOTHING)
            ->when($branch, fn ($q) => $q->whereIn('d.branch_id', (array) $branch))
            ->orderBy('d.document_date')->orderBy('d.id');
    }

    /** After a payment: the invoices that are paid up now need not be looked at again. @param  list<int>  $documents */
    public static function mark(array $documents): void
    {
        foreach (array_chunk($documents, 1000) as $some) {
            $charge = DB::table('sales_payments')->where('method', 'account')->whereIntegerInRaw('document_id', $some)->groupBy('document_id')->selectRaw('document_id, SUM(amount) as n')->pluck('n', 'document_id');
            $paid = DB::table('receipt_allocations')->whereIntegerInRaw('document_id', $some)->groupBy('document_id')->selectRaw('document_id, SUM(amount) as n')->pluck('n', 'document_id');
            [$done, $open] = $charge->keys()->partition(fn ($id) => (float) $charge[$id] - (float) ($paid[$id] ?? 0) <= self::NOTHING);
            foreach ([[1, $done], [0, $open]] as [$settled, $ids]) {
                DB::table('sales_payments')->where('method', 'account')->whereIntegerInRaw('document_id', $ids)->where('settled', '!=', $settled)->update(['settled' => $settled]);
            }
        }
    }

    /** Invoices that are marked as paid and are not. There should never be any. */
    public static function wrong(): int
    {
        return DB::query()->fromSub(self::marked(), 'x')->whereRaw('x.charge - x.paid > '.self::NOTHING)->count();
    }

    /** Puts every mark right. Returns how many were wrong or missing. */
    public static function check(): int
    {
        $wrong = DB::query()->fromSub(self::marked(), 'x')->whereRaw('x.charge - x.paid > '.self::NOTHING)->pluck('document_id');
        $missing = DB::query()->fromSub(self::marked(false), 'x')->whereRaw('x.charge - x.paid <= '.self::NOTHING)->pluck('document_id');
        self::mark($wrong->merge($missing)->map(intval(...))->all());

        return $wrong->count() + $missing->count();
    }

    private static function marked(bool $settled = true): Builder
    {
        return DB::table('sales_payments as p')->where('p.method', 'account')->where('p.settled', $settled)->groupBy('p.document_id')
            ->selectRaw('p.document_id, SUM(p.amount) as charge, (SELECT COALESCE(SUM(a.amount), 0) FROM receipt_allocations a WHERE a.document_id = p.document_id) as paid');
    }
}
