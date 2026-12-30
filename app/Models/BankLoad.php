<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One file from the bank. */
class BankLoad extends Model
{
    protected $fillable = ['bank_account_id', 'file_name', 'file_hash', 'lines', 'known', 'left_out', 'before', 'user_id'];

    protected $casts = ['before' => 'array'];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function statementLines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class, 'load_id');
    }
}
