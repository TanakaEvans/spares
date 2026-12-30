<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** One of our own people, or a partner. Has nothing to do with any shop's logins. */
class PlatformUser extends Authenticatable
{
    use CentralConnection;

    protected $table = 'platform_users';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'recovery_codes', 'invite_hash'];

    protected $casts = ['password' => 'hashed', 'two_factor_secret' => 'encrypted', 'recovery_codes' => 'encrypted:array', 'active' => 'boolean',
        'two_factor_confirmed_at' => 'datetime', 'locked_until' => 'datetime', 'last_login_at' => 'datetime', 'invite_expires_at' => 'datetime'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @param string $page route name without "platform.console." */
    public function may(string $page): bool
    {
        foreach (config("platform.roles.{$this->role}", []) as $pattern) {
            if (fnmatch($pattern, $page)) {
                return true;
            }
        }

        return false;
    }
}
