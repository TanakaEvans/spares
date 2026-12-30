<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesDocument extends Model
{
    use BelongsToBranch;
    use HasFactory;

    protected $fillable = [
        'document_number', 'document_type', 'status', 'customer_id', 'branch_id',
        'salesperson_id', 'discount_approved_by', 'document_date', 'expiry_date', 'parent_id',
        'subtotal_excl', 'discount_amount', 'vat_amount', 'deposits_total', 'total_incl',
        'gl_journal_id', 'credit_mode', 'reason', 'notes', 'posted_at', 'sale_key', 'vehicle_id', 'order_number', 'currency', 'exchange_rate', 'portal_user_id', 'from_portal',
    ];

    protected $casts = [
        'document_date' => 'date',
        'expiry_date' => 'date',
        'subtotal_excl' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'deposits_total' => 'decimal:2',
        'total_incl' => 'decimal:2',
        'posted_at' => 'datetime',
        'from_portal' => 'boolean',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(CustomerVehicle::class, 'vehicle_id')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    /** Supervisor who approved an over-limit discount on this invoice (2.1 rule 3). */
    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesDocumentLine::class, 'document_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class, 'document_id');
    }

    /** Exchange deposits taken with this invoice. */
    public function exchangeDeposits(): HasMany
    {
        return $this->hasMany(ExchangeDeposit::class, 'invoice_id');
    }

    public function special(): HasOne
    {
        return $this->hasOne(SpecialOrder::class, 'order_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function isExpired(): bool
    {
        return $this->document_type === 'quotation'
            && $this->expiry_date !== null
            && $this->expiry_date->isPast();
    }
}
