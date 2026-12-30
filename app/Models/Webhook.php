<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An address of another program that wants to know what happens here (10.16). */
class Webhook extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected $casts = ['events' => 'array', 'secret' => 'encrypted', 'is_active' => 'boolean', 'company_id' => 'integer'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
