<?php

namespace App\Platform\Services;

use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\PlatformUser;
use Illuminate\Support\Str;

/** Our own people: nobody is ever given a password, only a one-time link. */
class StaffService
{
    public const ROLES = ['owner' => 'Owner', 'billing' => 'Billing', 'support' => 'Support', 'technical' => 'Technical', 'partner' => 'Partner'];

    public function add(string $name, string $email, string $role, ?int $partnerId = null): string
    {
        if (! isset(self::ROLES[$role]) || ($role === 'partner') !== ($partnerId !== null)) {
            throw new RefusedException('Choose a role; a partner login needs a partner.');
        }
        $user = PlatformUser::create(['name' => $name, 'email' => Str::lower($email), 'role' => $role, 'partner_id' => $partnerId, 'password' => Str::random(40)]);

        return $this->link($user);
    }

    /** A new link also cuts the old phone and password off. */
    public function link(PlatformUser $user): string
    {
        $token = Str::random(48);
        $user->update(['invite_hash' => hash('sha256', $token), 'invite_expires_at' => now()->addDays(3), 'password' => Str::random(40),
            'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'recovery_codes' => null]);

        return route('platform.console.invite', $token);
    }

    public function setActive(PlatformUser $user, bool $active): void
    {
        if (! $active && $user->role === 'owner' && PlatformUser::where('role', 'owner')->where('active', true)->count() < 2) {
            throw new RefusedException('There must always be an owner.');
        }
        $user->update(['active' => $active]);
    }
}
