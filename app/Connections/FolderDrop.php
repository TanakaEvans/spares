<?php

namespace App\Connections;

use App\Exceptions\ConnectionRefusedException;
use Illuminate\Support\Facades\File;

/** A folder on our own computer, only where a shop has its own server. */
class FolderDrop implements Drop
{
    public function put(string $folder, string $name, string $file): void
    {
        $to = $this->at($folder).'/'.$name;
        File::copy($file, "{$to}.part"); // nobody reads half a file
        File::move("{$to}.part", $to);
    }

    public function waiting(string $folder): array
    {
        return collect(File::files($this->at($folder)))->map->getFilename()->filter(fn ($n) => (bool) preg_match('/^[^.].*\.csv$/i', $n))->sort()->values()->all();
    }

    public function get(string $folder, string $name, string $file): void
    {
        File::copy($this->at($folder).'/'.$name, $file);
    }

    public function done(string $folder, string $name): void
    {
        File::ensureDirectoryExists($done = $this->at($folder).'/done');
        File::move($this->at($folder).'/'.$name, "{$done}/".now()->format('Ymd-His')."-{$name}");
    }

    private function at(string $folder): string
    {
        $root = config('connections.folder');
        if (! $root || config('tenancy.enabled')) {
            throw new ConnectionRefusedException('There is no shared folder on this server.');
        }
        File::ensureDirectoryExists($path = rtrim($root, '/\\').'/'.trim($folder, '/\\'));
        if (! str_starts_with(str_replace('\\', '/', realpath($path)).'/', str_replace('\\', '/', realpath($root)).'/')) {
            throw new ConnectionRefusedException('This folder is outside the shared folder.');
        }

        return $path;
    }
}
