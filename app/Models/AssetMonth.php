<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The part of one month that was written off (7.14). */
class AssetMonth extends Model
{
    protected $fillable = ['fixed_asset_id', 'month', 'amount', 'journal_id'];

    protected $casts = ['month' => 'date', 'amount' => 'decimal:2'];
}
