<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Append-only record of what our own staff did. */
class PlatformAuditLog extends Model
{
    use CentralConnection;

    protected $table = 'platform_audit_logs';

    protected $guarded = [];

    public const UPDATED_AT = null;

    protected $casts = ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('The platform audit log cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('The platform audit log cannot be changed.'));
    }
}
