<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One account in one month (7.14). */
class BudgetLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['budget_id', 'branch_id', 'account_id', 'month', 'amount'];

    protected $casts = ['month' => 'date', 'amount' => 'decimal:2', 'account_id' => 'integer', 'branch_id' => 'integer'];
}
