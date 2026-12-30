<?php

namespace App\Models;

use App\Models\Concerns\PaidIn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money the customer paid before the job was invoiced. It comes off the invoice. */
class JobCardDeposit extends Model
{
    use PaidIn;

    protected $fillable = ['job_card_id', 'branch_id', 'amount', 'method', 'reference', 'pay_way_id', 'currency', 'exchange_rate', 'amount_fc', 'state', 'given_back_on', 'gl_journal_id', 'received_by'];

    protected $casts = ['amount' => 'decimal:2', 'amount_fc' => 'decimal:2', 'exchange_rate' => 'decimal:6', 'given_back_on' => 'date'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(GlJournal::class, 'gl_journal_id');
    }
}
