<?php

namespace App\Services;

use App\Fiscal\FiscalConnect;
use App\Platform\Services\BooksComparison;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * One whole shop in one locked file, to move it from its own PC to our server
 * or back. It carries the figures of the books, so the other side can prove
 * that every cent arrived.
 */
class ShopPackage
{
    private const FOLDERS = ['app/public', 'app/private'];

    public function __construct(private readonly BackupService $backups, private readonly BooksComparison $books) {}

    /** Works on the shop that is active now. */
    public function make(string $target, string $password): void
    {
        if (strlen($password) < 10) {
            throw new RuntimeException('Use a password of at least 10 letters.');
        }
        $dump = tempnam(sys_get_temp_dir(), 'sp');
        $zip = new ZipArchive;
        try {
            $this->backups->dumpTo($dump);
            if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException("Cannot write {$target}. Is there a file with that name?");
            }
            $zip->setPassword($password);
            $about = ['made' => now()->toDateTimeString(), 'driver' => config('database.connections.'.config('database.default').'.driver'), 'release' => config('tenancy.release'),
                // Signs the QR codes on documents already printed.
                'stamp_key' => DocumentStampService::key(), 'figures' => $this->books->figures()];
            $about['fiscal_keys'] = app(FiscalConnect::class)->keys(); // the file itself is locked with the password
            $zip->addFromString('about.json', json_encode($about, JSON_THROW_ON_ERROR));
            $zip->addFile($dump, 'database.sql');
            foreach (self::FOLDERS as $folder) {
                foreach (is_dir(storage_path($folder)) ? File::allFiles(storage_path($folder)) : [] as $f) {
                    $zip->addFile($f->getPathname(), 'files/'.$folder.'/'.str_replace('\\', '/', $f->getRelativePathname()));
                }
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $zip->setEncryptionIndex($i, ZipArchive::EM_AES_256);
            }
            if (! $zip->close()) {
                throw new RuntimeException('The package could not be written. Is the disk full?');
            }
        } finally {
            @unlink($dump);
        }
    }

    /**
     * Unpack into a new folder. The caller deletes it.
     *
     * @return array{dir:string,about:array}
     */
    public function open(string $file, string $password): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new RuntimeException("Cannot open {$file}.");
        }
        $zip->setPassword($password);
        $about = json_decode((string) $zip->getFromName('about.json'), true);
        if (! is_array($about)) {
            throw new RuntimeException('Wrong password, or not a SparesPro package.');
        }
        $dir = sys_get_temp_dir().'/sp-package-'.bin2hex(random_bytes(6));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            // Only our own places; a package can never write anywhere else.
            if (! preg_match('#^(about\.json|database\.sql|files/app/(public|private)/[^\\\\:]+)$#', $name) || str_contains($name, '..')) {
                throw new RuntimeException("Unexpected file in the package: {$name}");
            }
            File::ensureDirectoryExists(dirname("{$dir}/{$name}"));
            $from = $zip->getStream($name);
            if ($from === false || file_put_contents("{$dir}/{$name}", $from) === false) {
                throw new RuntimeException("Cannot unpack {$name}.");
            }
        }
        $zip->close();
        if ($about['driver'] !== config('database.connections.'.config('database.default').'.driver')) {
            File::deleteDirectory($dir);
            throw new RuntimeException("This package comes from another kind of database ({$about['driver']}).");
        }

        return ['dir' => $dir, 'about' => $about];
    }

    /** Put the files of an unpacked package in the storage of the shop that is active now. */
    public function placeFiles(string $dir): void
    {
        foreach (self::FOLDERS as $folder) {
            if (is_dir("{$dir}/files/{$folder}")) {
                File::copyDirectory("{$dir}/files/{$folder}", storage_path($folder));
            }
        }
    }

    /** @return list<string> figures that are not the same as when the package was made */
    public function different(array $about): array
    {
        $now = $this->books->figures();

        return array_values(array_filter(array_keys($about['figures'] + $now), fn ($k) => ($about['figures'][$k] ?? null) !== ($now[$k] ?? null)));
    }
}
