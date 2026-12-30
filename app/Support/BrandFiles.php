<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Logos. New ones live in the business's own storage and are served by the
 * `brand.logo` route; logos uploaded before that stay readable in public/uploads
 * on a one-business installation.
 */
class BrandFiles
{
    public static function store(UploadedFile $file): string
    {
        $name = 'brand/logo-'.Str::lower(Str::random(12)).'.'.($file->guessExtension() ?: 'png');
        $file->move(storage_path('app/public/brand'), basename($name));

        return $name;
    }

    /** Full path on disk, or null when there is no such file. */
    public static function path(?string $logo): ?string
    {
        $logo = ltrim((string) $logo, '/');
        if (preg_match('#^brand/logo-[a-z0-9]+\.[a-z]+$#', $logo)) {
            $path = storage_path('app/public/'.$logo);
        } elseif (! tenant() && preg_match('#^uploads/company/[A-Za-z0-9_.-]+$#', $logo)) {
            $path = public_path($logo);
        } else {
            return null;
        }

        return is_file($path) ? $path : null;
    }

    public static function url(?string $logo): ?string
    {
        return self::path($logo) ? route('brand.logo', ['v' => substr(md5((string) $logo), 0, 8)], false) : null;
    }

    public static function delete(?string $logo): void
    {
        if (str_starts_with(ltrim((string) $logo, '/'), 'brand/') && $path = self::path($logo)) {
            File::delete($path);
        }
    }
}
