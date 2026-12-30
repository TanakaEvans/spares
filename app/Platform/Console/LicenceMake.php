<?php

namespace App\Platform\Console;

use App\Services\LicenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class LicenceMake extends Command
{
    protected $signature = 'licence:make {business? : name on the licence} {--until= : last day, 2027-12-31} {--plan=SparesPro} {--without= : switches left out, with commas} {--branches=} {--people=} {--out= : file to write} {--new-key : make the pair of keys, once}';

    protected $description = 'Our side: sign a licence file for a shop that runs SparesPro on its own PC';

    public function handle(): int
    {
        if ($this->option('new-key')) {
            $pair = sodium_crypto_sign_keypair();
            $this->line('LICENCE_PRIVATE_KEY='.base64_encode(sodium_crypto_sign_secretkey($pair)));
            $this->line('LICENCE_PUBLIC_KEY='.base64_encode(sodium_crypto_sign_publickey($pair)));
            $this->warn('Keep the private key with us only, never on the PC of a shop. The public key goes into the .env of every in-shop installation.');

            return self::SUCCESS;
        }
        $key = (string) config('setup.licence_private_key');
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $this->option('until'));
        $without = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('without')))));
        if ($key === '' || ! $this->argument('business') || ! $day || array_diff($without, array_keys(config('features')))) {
            $this->error($key === '' ? 'LICENCE_PRIVATE_KEY is missing.' : 'Give a business name, --until=YYYY-MM-DD, and only switches from config/features.php.');

            return self::FAILURE;
        }
        $number = fn (string $o) => $this->option($o) === null ? null : (int) $this->option($o);
        $file = $this->option('out') ?: 'licence-'.Str::slug($this->argument('business')).'.json';
        file_put_contents($file, LicenceService::sign(['business' => $this->argument('business'), 'plan' => $this->option('plan'), 'until' => $day->format('Y-m-d'), 'without' => $without,
            'limits' => ['branches' => $number('branches'), 'users' => $number('people')]], $key));
        $this->info("Written: {$file}");

        return self::SUCCESS;
    }
}
