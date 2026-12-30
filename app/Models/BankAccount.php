<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'gl_account_id', 'account_number', 'bank_name', 'currency', 'is_active', 'csv_map', 'starts_on', 'opening_balance', 'statement_balance', 'statement_on', 'reconciled_to'];

    protected $casts = ['is_active' => 'boolean', 'csv_map' => 'array', 'starts_on' => 'date', 'statement_on' => 'date', 'reconciled_to' => 'date', 'opening_balance' => 'decimal:2', 'statement_balance' => 'decimal:2'];

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function statementLines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function loads(): HasMany
    {
        return $this->hasMany(BankLoad::class);
    }
}
