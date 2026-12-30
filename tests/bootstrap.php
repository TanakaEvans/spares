<?php

/*
 * Tests never touch the real storage folder. It holds live backups, uploads and
 * logs; an earlier test emptied storage/app/backups on every run. Each test
 * process gets its own throwaway folder (the suite may run in parallel parts).
 */
$storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sparespro-tests-'.getmypid();

foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'framework/testing', 'logs'] as $dir) {
    @mkdir($storage.'/'.$dir, 0777, true);
}

$_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = $storage;

register_shutdown_function(function () use ($storage) {
    // Only ever our own folder in the system's temp directory.
    if (! str_contains($storage, 'sparespro-tests-') || ! is_dir($storage)) {
        return;
    }
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($storage);
});

require __DIR__.'/../vendor/autoload.php';
