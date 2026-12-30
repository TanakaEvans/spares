<?php

namespace App\Platform\Services;

use App\Platform\Models\BackupCheck;
use App\Platform\Models\Business;
use App\Services\BackupService;
use App\Services\SettingsService;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** Backups of single businesses: take, copy away encrypted, put back, and prove that they can be put back. */
class BackupVault
{
    private const CHUNK = 1048576;

    public function __construct(private readonly BackupService $backups, private readonly SqlLoader $loader) {}

    /** @return string the file on this server */
    public function backup(Business $business): string
    {
        $file = $business->within(fn () => $this->backups->run());
        $business->update(['last_backup_at' => now()]);
        if ($dir = config('tenancy.backup.second_location')) {
            File::ensureDirectoryExists($dir.'/'.$business->id);
            $this->encrypt($file, $dir.'/'.$business->id.'/'.basename($file).'.enc');
            // Photos and signatures too. Within the business, because the folder and the days are its own.
            $business->within(fn () => app(FileCopies::class)->keep($dir.'/'.$business->id.'/files', (int) app(SettingsService::class)->get('backup.retention_days')));
        }

        return $file;
    }

    /** Put one business back to a backup. The present state is backed up first. @return string that safety copy */
    public function restore(Business $business, string $file): string
    {
        if (! is_file($file)) {
            throw new RuntimeException("Backup not found: {$file}");
        }
        $plain = $file;
        if (str_ends_with($file, '.enc')) {
            $plain = tempnam(sys_get_temp_dir(), 'sp');
            $this->decrypt($file, $plain);
        }
        $business->shut(); // a sale made between the safety copy and the end would be lost
        try {
            $safety = $this->backup($business);
            $business->within(function () use ($plain, $business) {
                $this->backups->putBack($plain);
                if ($dir = config('tenancy.backup.second_location')) {
                    app(FileCopies::class)->putBack($dir.'/'.$business->id.'/files');
                }
            });
        } finally {
            $business->openAgain();
            if ($plain !== $file) {
                @unlink($plain);
            }
        }

        return $safety;
    }

    /** Restore the newest backup into a spare database and compare it table by table. */
    public function check(Business $business): BackupCheck
    {
        $file = $this->backup($business);
        $spare = new Business(['id' => 'check', 'name' => 'Backup check']);
        $spare->setInternal('db_name', config('tenancy.database.prefix').'check_'.Str::lower(Str::random(6)));
        $spare->database()->makeCredentials();
        $manager = $spare->database()->manager();
        $manager->createDatabase($spare);
        try {
            $before = $business->within(fn () => $this->counts());
            $after = $spare->within(function () use ($file) {
                $this->loader->load(DB::connection(), $this->backups->readable($file));
                DB::purge('tenant');

                return $this->counts();
            });
            $different = array_keys(array_diff_assoc($before, $after) + array_diff_assoc($after, $before));

            return BackupCheck::create(['business_id' => $business->id, 'file' => basename($file), 'passed' => $different === [],
                'message' => $different === [] ? count($before).' tables match' : Str::limit('Different: '.implode(', ', $different), 480)]);
        } finally {
            DB::purge('tenant');
            $manager->deleteDatabase($spare);
            if (method_exists($manager, 'deleteUser')) {
                $manager->deleteUser($spare->database());
            }
            File::deleteDirectory(config('tenancy.central_storage').'/businesses/check');
        }
    }

    /** @return array<string, string> table => rows and checksum, without what changes by itself */
    public function counts(?Connection $db = null): array
    {
        $db ??= DB::connection();
        $out = [];
        foreach ($this->tables($db) as $table) {
            if (in_array($table, ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'read_copy_beats'], true)) {
                continue;
            }
            $sum = $db->getDriverName() === 'mysql' ? '/'.$db->selectOne("CHECKSUM TABLE `{$table}`")->Checksum : '';
            $out[$table] = $db->table($table)->count().$sum;
        }

        return $out;
    }

    /** @return list<string> */
    private function tables(Connection $db): array
    {
        return $db->getDriverName() === 'sqlite'
            ? array_column($db->select("select name from sqlite_master where type='table' and name not like 'sqlite_%'"), 'name')
            : array_map(fn ($r) => array_values((array) $r)[0], $db->select('SHOW TABLES'));
    }

    private function key(): string
    {
        $key = base64_decode((string) config('tenancy.backup.key'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('PLATFORM_BACKUP_KEY is missing or wrong. Make one with: php artisan platform:backup-key');
        }

        return $key;
    }

    public function encrypt(string $from, string $to): void
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        $in = fopen($from, 'rb');
        $out = fopen($to.'.part', 'wb');
        fwrite($out, $header);
        do {
            $chunk = (string) fread($in, self::CHUNK);
            $last = feof($in);
            fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $last
                ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
        } while (! $last);
        fclose($in);
        fclose($out);
        rename($to.'.part', $to);
    }

    public function decrypt(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(
            (string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $this->key());
        $tag = null;
        while (! feof($in) && ($chunk = stream_get_contents($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
            $part = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
            if ($part === false) {
                throw new RuntimeException('This backup is damaged or was made with another key.');
            }
            [$plain, $tag] = $part;
            fwrite($out, $plain);
        }
        fclose($in);
        fclose($out);
        if ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
            throw new RuntimeException('This backup is not complete.');
        }
    }
}
