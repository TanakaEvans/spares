<?php

namespace App\Services;

use App\Exceptions\LicenceRefusedException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * The in-shop edition: a licence file signed by us, read without internet.
 * A shop with an old licence can always sell, read and take its data along.
 * An installation without a licence key in its settings works as it always did.
 */
class LicenceService
{
    /** @return array{business:string,plan:string,until:string,without:list<string>,limits:array<string,?int>,made:string}|null */
    public function read(): ?array
    {
        return is_file($this->path()) ? $this->open((string) File::get($this->path())) : null;
    }

    public function used(): bool
    {
        return (string) config('setup.licence_key') !== '';
    }

    public function install(string $contents): array
    {
        $licence = $this->open($contents) ?? throw new LicenceRefusedException('This is not a SparesPro licence, or it was changed.');
        $now = $this->read();
        if ($now && $now['until'] > $licence['until'] && $now['made'] >= $licence['made']) {
            throw new LicenceRefusedException('This licence is older than the one you have.');
        }
        File::ensureDirectoryExists(dirname($this->path()));
        File::put($this->path(), $contents);
        app(EntitlementService::class)->forget();

        return $licence;
    }

    /** The same shape as a hosted plan (EntitlementService). Null: nothing is limited. */
    public function state(): ?array
    {
        if (! $this->used()) {
            return null;
        }
        $licence = $this->read();
        if (! $licence) {
            // Never lock a shop out over a lost file: it can go on, and is told.
            return ['status' => 'active', 'plan' => null, 'plan_key' => null, 'without' => [], 'limits' => [], 'until' => null];
        }
        $late = (int) Carbon::parse($licence['until'])->startOfDay()->diffInDays(today(), false);

        return ['status' => $late >= (int) config('platform.rules.limited_after_days.default') ? 'limited' : ($late > 0 ? 'late' : 'active'), 'plan' => $licence['plan'], 'plan_key' => null,
            'without' => $licence['without'], 'limits' => $licence['limits'], 'until' => $licence['until']];
    }

    /** Our side: sign a licence. */
    public static function sign(array $licence, string $privateKey): string
    {
        $data = json_encode($licence + ['made' => now()->toDateString(), 'id' => (string) Str::uuid()], JSON_THROW_ON_ERROR);

        return json_encode(['licence' => base64_encode($data), 'signature' => base64_encode(sodium_crypto_sign_detached($data, base64_decode($privateKey)))], JSON_PRETTY_PRINT);
    }

    private function open(string $contents): ?array
    {
        try {
            $file = json_decode($contents, true, 8, JSON_THROW_ON_ERROR);
            $data = base64_decode((string) ($file['licence'] ?? ''), true);
            $good = sodium_crypto_sign_verify_detached(base64_decode((string) ($file['signature'] ?? '')), (string) $data, base64_decode((string) config('setup.licence_key')));
            $licence = $good ? json_decode($data, true, 8, JSON_THROW_ON_ERROR) : null;

            return is_array($licence) && isset($licence['business'], $licence['until'], $licence['made']) ? $licence + ['plan' => 'SparesPro', 'without' => [], 'limits' => []] : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function path(): string
    {
        return storage_path('app/licence.json');
    }
}
