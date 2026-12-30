<?php

namespace App\Platform\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/**
 * Loads one of our own database copies (BackupService) one statement at a time,
 * so a fault stops it at once and no server packet limit is reached.
 */
class SqlLoader
{
    public function load(Connection $db, string $file): int
    {
        if ($db->getDriverName() === 'sqlite') {
            $target = $db->getDatabaseName();
            $db->disconnect();
            if (! copy($file, $target)) {
                throw new RuntimeException("Could not copy {$file}");
            }

            return 1;
        }

        $in = gzopen($file, 'rb'); // reads plain files too
        if ($in === false) {
            throw new RuntimeException("Could not open {$file}");
        }

        $pdo = $db->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $sql = '';
        $count = 0;
        try {
            while (($line = gzgets($in)) !== false) {
                if ($sql === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                    continue;
                }
                $sql .= $line;
                if (str_ends_with(rtrim($line), ';')) {
                    $pdo->exec($sql);
                    $sql = '';
                    $count++;
                }
            }
            if (trim($sql) !== '') {
                throw new RuntimeException('The database copy ends in the middle of a statement; it is damaged.');
            }
        } finally {
            gzclose($in);
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        return $count;
    }
}
