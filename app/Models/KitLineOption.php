<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitLineOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['kit_line_id', 'level', 'part_id'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class)->withTrashed();
    }
}
