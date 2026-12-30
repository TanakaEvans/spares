<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** What the bank says happened. Written only by BankService. */
class BankStatementLine extends Model
{
    protected $fillable = ['bank_account_id', 'load_id', 'fingerprint', 'txn_date', 'description', 'amount', 'reconciled', 'done_how', 'done_by'];

    protected $casts = ['txn_date' => 'date', 'amount' => 'decimal:2', 'reconciled' => 'boolean'];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function journalLines(): BelongsToMany
    {
        return $this->belongsToMany(GlJournalLine::class, 'bank_matches')->withTimestamps();
    }
}
