<?php

namespace App\Platform\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * Photos, signatures and slips of the shop that is active now, copied away
 * encrypted. Each file is copied once. A file that was removed here is kept
 * there for some weeks, in case it was removed by mistake.
 */
class FileCopies
{
    private const FOLDERS = ['private', 'public'];

    public function __construct(private readonly BackupVault $vault) {}

    /** @return int how many files were new */
    public function keep(string $to, int $days): int
    {
        $new = 0;
        $here = [];
        foreach (self::FOLDERS as $folder) {
            $from = storage_path("app/{$folder}");
            foreach (is_dir($from) ? File::allFiles($from) : [] as $file) {
                $name = $folder.'/'.str_replace('\\', '/', $file->getRelativePathname()).'.enc';
                $here[$name] = true;
                $copy = "{$to}/{$name}";
                if (is_file($copy) && filemtime($copy) >= $file->getMTime()) {
                    continue;
                }
                File::ensureDirectoryExists(dirname($copy));
                $this->vault->encrypt($file->getPathname(), $copy);
                $new++;
            }
        }
        foreach (is_dir($to) ? File::allFiles($to) : [] as $copy) {
            $name = str_replace('\\', '/', $copy->getRelativePathname());
            if (preg_match('/\.gone-(\d{8})$/', $name, $m)) {
                if (Carbon::createFromFormat('Ymd', $m[1])->lt(now()->subDays($days))) {
                    File::delete($copy->getPathname());
                }
            } elseif (str_ends_with($name, '.enc') && ! isset($here[$name])) {
                rename($copy->getPathname(), $copy->getPathname().'.gone-'.now()->format('Ymd'));
            }
        }

        return $new;
    }

    /** Files that are missing here come back; what is here stays as it is. */
    public function putBack(string $from): int
    {
        $back = 0;
        foreach (is_dir($from) ? File::allFiles($from) : [] as $copy) {
            $name = str_replace('\\', '/', $copy->getRelativePathname());
            $target = storage_path('app/'.substr($name, 0, -4));
            if (! str_ends_with($name, '.enc') || is_file($target)) {
                continue;
            }
            File::ensureDirectoryExists(dirname($target));
            $this->vault->decrypt($copy->getPathname(), $target);
            $back++;
        }

        return $back;
    }
}
