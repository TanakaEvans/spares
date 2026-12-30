<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

/**
 * Everything the business owns, in one file it can open without us: each list
 * as a file for Excel, plus logos. Passwords, sign-in links and the workings of
 * the program are left out.
 */
class MyDataExport
{
    /** Tables that are ours or are secrets, not the shop's records. */
    public const LEFT_OUT = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'login_links', 'health_check_runs', 'system_routes', 'system_modules', 'role_routes',
        'notifications', 'page_guides', 'personal_access_tokens'];

    private const SECRET = ['password', 'remember_token', 'two_factor_secret', 'two_factor_last_step', 'recovery_codes', 'token', 'token_hash', 'failed_login_attempts', 'locked_at', 'private_key', 'certificate'];

    /** Files with names people look for first. */
    private const NAMES = ['auth_users' => 'people', 'auth_roles' => 'roles', 'auth_user_roles' => 'people_roles', 'sales_documents' => 'invoices_quotes_orders_credit_notes', 'sales_document_lines' => 'invoice_and_order_lines',
        'goods_received_notes' => 'goods_received', 'gl_journals' => 'journals', 'gl_journal_lines' => 'journal_lines', 'gl_accounts' => 'accounts', 'stock_ledger' => 'stock_movements'];

    /** @return list<string> */
    public function tables(): array
    {
        return collect(Schema::getTables(DB::connection()->getDriverName() === 'sqlite' ? null : DB::connection()->getDatabaseName()))->pluck('name')
            ->reject(fn (string $t) => in_array($t, self::LEFT_OUT, true) || str_starts_with($t, 'sqlite_'))->unique()->sort()->values()->all();
    }

    /** Builds the file and returns its path; the caller deletes it after sending. */
    public function build(): string
    {
        $dir = storage_path('app/private/my-data-'.uniqid());
        File::ensureDirectoryExists($dir);
        $path = $dir.'.zip';
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $counts = [];
            foreach ($this->tables() as $table) {
                $name = self::NAMES[$table] ?? $table;
                $counts[$name] = $this->write($table, $file = "{$dir}/{$name}.csv");
                $zip->addFile($file, "lists/{$name}.csv");
            }
            if (File::isDirectory($brand = storage_path('app/public/brand'))) {
                foreach (File::files($brand) as $file) {
                    $zip->addFile($file->getPathname(), 'pictures/'.$file->getFilename());
                }
            }
            $zip->addFromString('READ ME.txt', $this->readMe($counts));
            $zip->close();
        } finally {
            File::deleteDirectory($dir);
        }

        return $path;
    }

    private function write(string $table, string $file): int
    {
        $columns = array_values(array_diff(Schema::getColumnListing($table), self::SECRET));
        $out = fopen($file, 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $columns, ',', '"', '', "\n");
        $rows = 0;
        foreach (DB::table($table)->select($columns)->orderBy($columns[0])->cursor() as $row) {
            fputcsv($out, array_map(self::safe(...), array_values((array) $row)), ',', '"', '', "\n");
            $rows++;
        }
        fclose($out);

        return $rows;
    }

    /** A name that begins like a formula must stay a name when Excel opens it. */
    private static function safe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=@\t\r]|^[+\-](?![\d\s.,()\-]+$)/', $value) ? "'".$value : $value;
    }

    private function readMe(array $counts): string
    {
        $lines = collect($counts)->map(fn ($n, $name) => sprintf('%-45s %d', "{$name}.csv", $n))->implode("\r\n");

        return "Everything your business has in SparesPro\r\nMade on ".now()->format('d M Y H:i')."\r\n\r\n"
            ."Open the files in the folder \"lists\" with Excel. A column that ends in _id points to\r\nthe \"id\" column of another list: customer_id in invoices is the id in customers.\r\n"
            ."Passwords are left out.\r\n\r\nList and number of lines:\r\n\r\n{$lines}\r\n";
    }
}
