<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One time a paper was sent to somebody, with the link they got. */
class DocumentSend extends Model
{
    protected $fillable = ['kind', 'document_id', 'number', 'customer_id', 'supplier_id', 'channel', 'sent_to', 'body', 'user_id', 'token', 'expires_at', 'opened_at', 'times_opened'];

    protected $hidden = ['token'];

    protected $casts = ['expires_at' => 'datetime', 'opened_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function works(): bool
    {
        return $this->token !== null && $this->expires_at?->isFuture();
    }

    /** @return array<string, mixed> for the screens */
    public function row(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'document_id' => $this->document_id, 'number' => $this->number, 'channel' => $this->channel, 'to' => $this->sent_to, 'by' => $this->user?->name,
            'at' => $this->created_at->toIso8601String(), 'opened_at' => $this->opened_at?->toIso8601String(), 'works' => $this->works()];
    }
}
