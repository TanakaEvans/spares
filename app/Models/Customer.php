<?php

namespace App\Models;

use App\Services\ExceptionAlerts;
use App\Models\Concerns\Auditable;
use App\Services\ArReceiptService;
use App\Services\OpenInvoices;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Customer extends Model
{
    use Auditable;

    /** Audited events (rule 10). */
    protected static array $auditEvents = ['created', 'updated', 'deleted'];

    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_number',
        'sister_company_id', 'type', 'name', 'trading_name', 'vat_number', 'tin',
        'email', 'phone', 'address', 'city', 'customer_group_id',
        'price_list_id', 'payment_terms_days', 'credit_limit', 'on_hold',
        'hold_reason', 'is_walk_in', 'is_active', 'notes', 'no_follow_ups', 'needs_order_number',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'on_hold' => 'boolean',
        'is_walk_in' => 'boolean',
        'no_follow_ups' => 'boolean',
        'needs_order_number' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updated(fn (self $c) => $c->wasChanged('credit_limit') ? app(ExceptionAlerts::class)->creditRaised($c, (float) $c->getOriginal('credit_limit'), (float) $c->credit_limit) : null);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SalesDocument::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CustomerReceipt::class);
    }

    /** Work that still needs this person's details. */
    public function laybysOpen(): bool
    {
        return Layby::where('customer_id', $this->id)->where('status', 'active')->exists()
            || JobCard::where('customer_id', $this->id)->whereNotIn('status', JobCard::OVER)->exists();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public static function walkIn(): self
    {
        return static::where('is_walk_in', true)->firstOrFail();
    }

    /** What the till and payment screens need to know about a customer. */
    public function forPicker(): array
    {
        $balance = $this->arBalance();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'customer_number' => $this->customer_number,
            'is_walk_in' => (bool) $this->is_walk_in,
            'on_hold' => (bool) $this->on_hold,
            'credit_limit' => (float) $this->credit_limit,
            'ar_balance' => $balance,
            'available_credit' => round((float) $this->credit_limit - $balance, 2),
        ];
    }

    /**
     * Outstanding account balance = on-account sale portions − account-mode
     * credit notes − receipts. Mirrors this customer's slice of the Trade
     * Debtors control (1210).
     */
    public function arBalance(): float
    {
        return self::balances([$this->id])[$this->id] ?? 0.0;
    }

    /**
     * What customers owe us, in three questions to the database however many they are. A customer who never
     * bought or paid on account is not in the answer.
     *
     * @param  list<int>|null  $ids  null: everybody
     * @param  int|list<int>|null  $branches  only with everybody: what they owe these branches
     * @return array<int, float>
     */
    public static function balances(?array $ids = null, int|array|null $branches = null): array
    {
        if ($ids === null) {
            // Everybody: what is still open less what nobody was marked paid with. It comes to the same, without adding up every sale there ever was.
            $balances = DB::query()->fromSub(OpenInvoices::query($branches)->reorder()->select(['d.customer_id', DB::raw('o.charge - o.paid as owing')]), 'x')->groupBy('customer_id')->selectRaw('customer_id, SUM(owing) as n')->pluck('n', 'customer_id')->all();
            foreach (app(ArReceiptService::class)->credits(null, $branches) as $id => $credit) {
                $balances[$id] = (float) ($balances[$id] ?? 0) - $credit;
            }

            return array_map(fn ($n) => round((float) $n, 2), $balances);
        }
        $of = fn ($q, string $column) => $q->whereIn($column, $ids);
        $sums = [
            $of(DB::table('sales_payments as p')->join('sales_documents as d', 'd.id', '=', 'p.document_id')->where('p.method', 'account')
                ->where('d.document_type', 'invoice')->where('d.status', 'posted'), 'd.customer_id')->groupBy('d.customer_id')->selectRaw('d.customer_id as id, SUM(p.amount) as n'),
            $of(DB::table('sales_documents')->where('document_type', 'credit_note')->where('status', 'posted')->where('credit_mode', 'account'), 'customer_id')
                ->groupBy('customer_id')->selectRaw('customer_id as id, -SUM(total_incl) as n'),
            $of(DB::table('customer_receipts'), 'customer_id')->groupBy('customer_id')->selectRaw('customer_id as id, -SUM(amount) as n'),
        ];
        $balances = [];
        foreach ($sums as $sum) {
            foreach ($sum->get() as $row) {
                $balances[$row->id] = round(($balances[$row->id] ?? 0) + (float) $row->n, 2);
            }
        }

        return $balances;
    }

    /** Resolve the customer's effective price list: own → group's → default retail. */
    public function effectivePriceList(): ?PriceList
    {
        return $this->priceList
            ?? $this->group?->priceList
            ?? PriceList::where('is_default', true)->first();
    }

    /** Search as you type: customers with this name, number or phone, without the walk-in customer. */
    public static function pick(string $q): array
    {
        $q = trim($q);

        return mb_strlen($q) < 2 ? [] : static::where('is_walk_in', false)->active()
            ->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('customer_number', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
            ->orderBy('name')->limit(8)->get(['id', 'name', 'customer_number'])
            ->map(fn (self $c) => ['id' => $c->id, 'name' => $c->name, 'customer_number' => $c->customer_number])->all();
    }
}
