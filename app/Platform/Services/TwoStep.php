<?php

namespace App\Platform\Services;

use App\Models\User;
use App\Platform\Models\PlatformUser;
use Illuminate\Support\Str;

/** Six-digit codes from a phone app (TOTP, RFC 6238): for our own staff, and for people in a shop who want it. */
class TwoStep
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const NOTHING = ['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'recovery_codes' => null];

    public function secret(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public function uri(string $secret, string $who, string $at = 'SparesPro console'): string
    {
        return 'otpauth://totp/'.rawurlencode("{$at}:{$who}").'?secret='.$secret.'&issuer='.rawurlencode($at);
    }

    public function code(string $secret, int $step): string
    {
        $bits = implode('', array_map(fn ($c) => str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT), str_split($secret)));
        $key = implode('', array_map(fn ($b) => chr((int) bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $at = ord($hash[19]) & 0xF;

        return str_pad((string) ((unpack('N', substr($hash, $at, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Each code works once; half a minute of clock difference is forgiven. */
    public function check(PlatformUser|User $user, string $given): bool
    {
        $given = preg_replace('/\s/', '', $given);

        return $user->getConnection()->transaction(function () use ($user, $given) {
            $user = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            $now = intdiv(now()->timestamp, 30);
            foreach ([$now, $now - 1, $now + 1] as $step) {
                if ($step > (int) $user->two_factor_last_step && hash_equals($this->code($user->two_factor_secret, $step), $given)) {
                    $user->forceFill(['two_factor_last_step' => $step])->saveQuietly();

                    return true;
                }
            }

            return false;
        });
    }

    /** @return list<string> shown once */
    public function newRecoveryCodes(PlatformUser|User $user): array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes)])->saveQuietly();

        return $codes;
    }

    public function useRecoveryCode(PlatformUser|User $user, string $given): bool
    {
        return $user->getConnection()->transaction(function () use ($user, $given) {
            $user = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            $hash = hash('sha256', Str::lower(trim($given)));
            $codes = $user->recovery_codes ?? [];
            if (! in_array($hash, $codes, true)) {
                return false;
            }
            $user->forceFill(['recovery_codes' => array_values(array_diff($codes, [$hash]))])->saveQuietly();

            return true;
        });
    }

    /** Back to the password only. */
    public function forget(User $user): void
    {
        $user->forceFill(self::NOTHING)->saveQuietly();
    }

    /** A shop that moved to another server: the secrets were locked with the key of the old one and cannot be read here. */
    public function forgetEverybody(): void
    {
        User::whereNotNull('two_factor_secret')->toBase()->update(self::NOTHING);
    }
}
