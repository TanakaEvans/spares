<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A file that goes out or comes in by itself (10.16). */
class FileJob extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected $casts = ['password' => 'encrypted', 'is_active' => 'boolean', 'next_at' => 'datetime', 'port' => 'integer', 'branch_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(FileRun::class)->latest('id');
    }
}
