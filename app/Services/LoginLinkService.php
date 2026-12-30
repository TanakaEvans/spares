<?php

namespace App\Services;

use App\Models\LoginLink;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** One-time links with which a new person chooses a password, so no shared password is ever handed out. */
class LoginLinkService
{
    /** Returns the secret part of the link. Any earlier unused link of this person stops working. */
    public function create(User $user, CarbonInterface $expires, ?int $by = null): string
    {
        $token = Str::random(48);
        DB::transaction(function () use ($user, $expires, $by, $token) {
            LoginLink::where('user_id', $user->id)->whereNull('used_at')->delete();
            LoginLink::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => $expires, 'created_by' => $by]);
        });

        return $token;
    }

    public function find(string $token): ?LoginLink
    {
        return LoginLink::with('user')->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')->where('expires_at', '>', now())->first();
    }

    /** Set the password and use the link up. Null when somebody was quicker. */
    public function use(string $token, string $password, ?CarbonInterface $passwordExpires = null): ?User
    {
        return DB::transaction(function () use ($token, $password, $passwordExpires) {
            $link = LoginLink::where('token_hash', hash('sha256', $token))->whereNull('used_at')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $link || $link->user?->status !== 'active') {
                return null;
            }
            $link->update(['used_at' => now()]);
            $link->user->update([
                'password' => Hash::make($password), 'password_changed_at' => now(), 'password_expires_at' => $passwordExpires,
                'failed_login_attempts' => 0, 'locked_at' => null,
            ]);

            return $link->user;
        });
    }
}
