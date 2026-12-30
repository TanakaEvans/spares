<?php

namespace App\Platform\Services;

use App\Platform\Models\PlatformAuditLog;
use Illuminate\Support\Facades\Auth;

/** Who of us did what, when and why. */
class PlatformAudit
{
    public function record(string $event, ?string $businessId = null, ?string $reason = null, ?array $before = null, ?array $after = null): void
    {
        PlatformAuditLog::create([
            'platform_user_id' => Auth::guard('platform')->id(), 'business_id' => $businessId, 'event' => $event, 'reason' => $reason,
            'before' => $before, 'after' => $after, 'ip' => request()?->ip(), 'created_at' => now(),
        ]);
    }
}
