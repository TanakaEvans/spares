<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message to another program, and what came of it. */
class WebhookDelivery extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['next_at' => 'datetime', 'sent_at' => 'datetime', 'tries' => 'integer'];

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }
}
