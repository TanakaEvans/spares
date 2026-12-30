<?php

namespace App\Platform\Console;

use Illuminate\Console\Command;

class PlatformBackupKey extends Command
{
    protected $signature = 'platform:backup-key';

    protected $description = 'Make a key for encrypting backups kept in the second location';

    public function handle(): int
    {
        $this->line('PLATFORM_BACKUP_KEY='.base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen()));
        $this->warn('Put this in .env AND keep a copy somewhere safe away from the server. Without it the second copies cannot be opened.');

        return self::SUCCESS;
    }
}
