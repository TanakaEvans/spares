<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Companies;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use Auditable;

    /** Audited events (rule 10). */
    protected static array $auditEvents = ['created', 'updated', 'deleted'];

    use HasFactory, SoftDeletes;

    protected $fillable = [
        'supplier_number',
        'sister_company_id', 'name', 'trading_name', 'type', 'tax_number', 'vat_number',
        'currency_id', 'payment_terms_days', 'credit_limit', 'lead_time_days',
        'minimum_order_value', 'email', 'phone', 'address', 'city', 'country',
        'bank_name', 'bank_branch_code', 'bank_account_name', 'bank_account_number',
        'is_active', 'notes', 'does_outside_work',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'minimum_order_value' => 'decimal:2',
        'is_active' => 'boolean', 'does_outside_work' => 'boolean',
    ];

    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class);
    }

    public function priceLists(): HasMany
    {
        return $this->hasMany(SupplierPriceList::class);
    }

    public function activePriceList(): HasOne
    {
        return $this->hasOne(SupplierPriceList::class)->where('status', 'active');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SupplierInvoice::class);
    }

    public function grns(): HasMany
    {
        return $this->hasMany(GoodsReceivedNote::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SupplierReturn::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** Parts this supplier is approved (or preferred) for. */
    public function approvedParts(): HasMany
    {
        return $this->hasMany(ApprovedSupplier::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Expenses that were not paid at once. */
    public function bills(): HasMany
    {
        return $this->hasMany(Expense::class)->where('paid_from', 'later')->where('status', '!=', 'cancelled');
    }

    /** Posted, unsettled AP balance: invoices + bills − credited returns − payments. */
    public function apBalance(): float
    {
        return self::balances([$this->id])[$this->id] ?? 0.0;
    }

    /**
     * What we owe suppliers, in four questions to the database however many they are.
     *
     * @param  list<int>|null  $ids  null: everybody
     * @param  int|list<int>|null  $branches  null: owed by every branch
     * @return array<int, float>
     */
    public static function balances(?array $ids = null, int|array|null $branches = null): array
    {
        $sum = fn ($q, string $column, int $sign) => $q->when($ids !== null, fn ($x) => $x->whereIn('supplier_id', $ids))->toBase()
            ->groupBy('supplier_id')->selectRaw("supplier_id as id, {$sign} * SUM({$column}) as n")->get();
        $at = fn ($q) => $q->when($branches, fn ($x) => $x->whereIn('branch_id', (array) $branches));
        $balances = [];
        foreach ([
            $sum(SupplierInvoice::where('status', 'posted')->when($branches, fn ($q) => $q->where(fn ($x) => $x->whereHas('grn', $at)->when(in_array(Companies::NO_BRANCH, (array) $branches, true), fn ($n) => $n->orWhereNull('grn_id')))), 'total', 1),
            $sum($at(Expense::query())->where('paid_from', 'later')->where('status', '!=', 'cancelled')->whereNotNull('supplier_id'), 'total', 1),
            $sum($at(SupplierReturn::query())->where('status', 'credited'), 'credit_total', -1),
            $sum($at(SupplierPayment::query()), 'amount', -1),
        ] as $rows) {
            foreach ($rows as $row) {
                $balances[$row->id] = round(($balances[$row->id] ?? 0) + (float) $row->n, 2);
            }
        }

        return $balances;
    }
}
