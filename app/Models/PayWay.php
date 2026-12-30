<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A way to pay beside plain cash, card and EFT in the currency of the books, such as EcoCash or cash in ZiG. */
class PayWay extends Model
{
    use Auditable, HasFactory;

    protected $fillable = ['code', 'name', 'method', 'currency', 'gl_account_id', 'needs_reference', 'fiscal_type', 'is_active', 'sort_order'];

    protected $casts = ['needs_reference' => 'boolean', 'is_active' => 'boolean'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }
}
