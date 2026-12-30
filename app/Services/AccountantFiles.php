<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\GlAccount;
use App\Models\GlPeriod;
use App\Models\Supplier;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ZipArchive;

/** Journals and lists in the layout of the accountant's program (docs/modules/07-finance-accounts/7.12-for-the-accountant.md). */
class AccountantFiles
{
    public const LAYOUTS = ['plain' => 'Excel', 'sage' => 'Sage Accounting', 'pastel' => 'Sage 50 Pastel', 'xero' => 'Xero'];

    private const HEADINGS = [
        'plain' => ['Date', 'Entry', 'Words', 'Account', 'Account name', 'Debit', 'Credit', 'Branch', 'Reference'],
        'sage' => ['Reference', 'Date', 'Description', 'Nominal Code', 'Details', 'Include on VAT/Tax Return?', 'Debit', 'Credit', 'Analysis Type 1', 'Analysis Type 2', 'Analysis Type 3', 'Exchange Rate'],
        'pastel' => null, // Pastel refuses a file with a heading
        'xero' => ['*Narration', '*Date', 'Description', '*AccountCode', '*TaxRate', '*Amount'],
    ];

    /** Lines in one file, as far as we know what the program takes. Sage Accounting: half a megabyte. */
    private const MOST = ['plain' => PHP_INT_MAX, 'sage' => 2000, 'pastel' => PHP_INT_MAX, 'xero' => 300];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return string the path of a CSV, or of a ZIP when it became more than one; the caller deletes it */
    public function journals(string $layout, string $from, string $to, bool $perDay): string
    {
        $dir = storage_path('app/private/accountant-'.uniqid());
        File::ensureDirectoryExists($dir);
        try {
            $files = [];
            $out = null;
            $lines = 0;
            foreach ($this->entries($from, $to, $perDay) as $entry) {
                if ($out === null || $lines + count($entry['lines']) > self::MOST[$layout]) {
                    $out && fclose($out);
                    $files[] = $file = sprintf('%s/journals-%s-%02d.csv', $dir, $layout, count($files) + 1);
                    $out = $this->open($file, self::HEADINGS[$layout], $layout === 'plain');
                    $lines = 0;
                }
                foreach ($this->lines($layout, $entry) as $row) {
                    fputcsv($out, array_map(self::safe(...), $row), ',', '"', '', "\r\n");
                    $lines++;
                }
            }
            if ($out === null) {
                $files[] = $file = "{$dir}/journals-{$layout}-01.csv";
                $out = $this->open($file, self::HEADINGS[$layout], $layout === 'plain');
            }
            fclose($out);
            if (count($files) === 1) {
                rename($files[0], $path = "{$dir}.csv");

                return $path;
            }
            $zip = new ZipArchive;
            $zip->open($path = "{$dir}.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($files as $file) {
                $zip->addFile($file, basename($file));
            }
            $zip->close();

            return $path;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * Whole entries, each with lines that balance.
     *
     * @return Generator<array{date:string,number:string,words:string,lines:list<array{account:object,debit:float,credit:float,words:string,branch:?string,reference:?string}>}>
     */
    private function entries(string $from, string $to, bool $perDay): Generator
    {
        $accounts = GlAccount::get(['id', 'account_code', 'name', 'export_code'])->keyBy('id');
        $query = DB::table('gl_journal_lines as l')->join('gl_journals as j', 'j.id', '=', 'l.journal_id')
            ->whereIn('j.status', ['posted', 'reversed'])->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $to);
        if ($perDay) {
            $rows = $query->groupBy('j.journal_date', 'l.account_id')->orderBy('j.journal_date')->orderBy('l.account_id')
                ->selectRaw('j.journal_date d, l.account_id a, SUM(l.debit - l.credit) n')->get();
            foreach ($rows->groupBy('d') as $day => $some) {
                $day = Carbon::parse($day);
                $words = 'All entries of '.$day->format('j M Y');
                $lines = $some->filter(fn ($r) => round((float) $r->n, 2) != 0.0)->map(fn ($r) => ['account' => $accounts[$r->a], 'debit' => max(0, round((float) $r->n, 2)), 'credit' => max(0, -round((float) $r->n, 2)), 'words' => $words, 'branch' => null, 'reference' => null])->values()->all();
                if ($lines) {
                    yield ['date' => $day->toDateString(), 'number' => 'D'.$day->format('ymd'), 'words' => $words, 'lines' => $lines];
                }
            }

            return;
        }
        $rows = $query->leftJoin('branches as b', 'b.id', '=', 'j.branch_id')->orderBy('j.journal_date')->orderBy('j.id')->orderBy('l.id')
            ->select('j.id', 'j.journal_number', 'j.journal_date', 'j.description as words', 'j.reference', 'l.account_id', 'l.debit', 'l.credit', 'l.description as detail', 'b.name as branch')->cursor();
        $entry = null;
        foreach ($rows as $r) {
            if ($entry && $entry['id'] !== $r->id) {
                yield $entry;
                $entry = null;
            }
            $entry ??= ['id' => $r->id, 'date' => Carbon::parse($r->journal_date)->toDateString(), 'number' => $r->journal_number, 'words' => $r->words, 'lines' => []];
            $entry['lines'][] = ['account' => $accounts[$r->account_id], 'debit' => (float) $r->debit, 'credit' => (float) $r->credit, 'words' => $r->detail ?: $r->words, 'branch' => $r->branch, 'reference' => $r->reference];
        }
        if ($entry) {
            yield $entry;
        }
    }

    private function lines(string $layout, array $entry): array
    {
        $date = Carbon::parse($entry['date'])->format('d/m/Y');
        $money = fn (float $n) => number_format($n, 2, '.', '');
        $cut = fn (?string $s, int $most) => mb_substr(trim((string) $s), 0, $most);
        $period = $layout === 'pastel' ? $this->period($entry['date']) : null;

        return array_map(function (array $l) use ($layout, $entry, $date, $money, $cut, $period) {
            $code = $l['account']->export_code ?: $l['account']->account_code;
            $amount = $money($l['debit'] - $l['credit']);

            return match ($layout) {
                'plain' => [$entry['date'], $entry['number'], $entry['words'], $l['account']->account_code, $l['account']->name, $money($l['debit']), $money($l['credit']), $l['branch'] ?? '', $l['reference'] ?? ''],
                'sage' => [$cut($entry['number'], 75), $date, $cut($entry['words'], 200), $code, $cut($l['words'], 200), 'N', $money($l['debit']), $money($l['credit']), '', '', '', ''],
                // period, date, ledger, account, reference, words, amount, tax type, tax, open item, project, contra, rate, bank rate, batch, discount tax, discount, amount at home
                'pastel' => [$period, $date, 'G', $l['account']->export_code ?: str_pad($l['account']->account_code, 7, '0'), self::short($entry['number']), $cut($l['words'], 36), $amount, 0, '0.00', '', '', '', 1, 1, 1, 0, '0.00', $amount],
                'xero' => [$cut($entry['number'].' '.$entry['words'], 4000), $date, $cut($l['words'], 4000), $code, $this->settings->get('money.xero_no_tax'), $amount],
            };
        }, $entry['lines']);
    }

    /** Pastel has eight places: JNL-20261223-0008 becomes 12230008, the month, the day and the number. */
    private static function short(string $number): string
    {
        return strlen($number) <= 8 ? $number : substr(preg_replace('/[^A-Z0-9]/i', '', $number), -8);
    }

    /** @var array<string, int> only while one file is made */
    private array $periods = [];

    private function period(string $date): int
    {
        return $this->periods[substr($date, 0, 7)] ??= (int) (GlPeriod::whereHas('year', fn ($q) => $q->ofCompany(app(Companies::class)->onScreen()?->id))->untilDay('start_date', $date)->fromDay('end_date', $date)->value('period_number') ?? (int) substr($date, 5, 2));
    }

    /** Everybody with what is owed on that day. @return array{0:list<string>,1:list<array>} */
    public function people(string $who, string $layout, string $day): array
    {
        $customers = $who === 'customers';
        $number = $customers ? 'customer_number' : 'supplier_number';
        $all = ($customers ? Customer::query()->where('is_walk_in', false) : Supplier::query())->orderBy('name')->get();
        if ($layout === 'xero') {
            return [['*ContactName', 'AccountNumber', 'EmailAddress', 'POAddressLine1', 'POCity', 'POCountry', 'PhoneNumber', 'TaxNumber'],
                $all->map(fn ($p) => array_map(self::safe(...), [$p->name, $p->{$number}, $p->email, $p->address, $p->city, $p->country ?? '', $p->phone, $p->vat_number]))->all()];
        }
        $owed = collect(app(BalancesAt::class)->{$who}($day)['rows'])->pluck('total', 'number');

        return [['Number', 'Name', 'Email', 'Phone', 'Address', 'Town', 'VAT number', 'Days to pay', $customers ? 'Owes us' : 'We owe'],
            $all->map(fn ($p) => array_map(self::safe(...), [$p->{$number}, $p->name, $p->email, $p->phone, $p->address, $p->city, $p->vat_number, $p->payment_terms_days, number_format((float) ($owed[$p->{$number}] ?? 0), 2, '.', '')]))->all()];
    }

    /** @return resource */
    private function open(string $file, ?array $heading, bool $mark)
    {
        $out = fopen($file, 'w');
        $mark && fwrite($out, "\xEF\xBB\xBF");
        $heading && fputcsv($out, $heading, ',', '"', '', "\r\n");

        return $out;
    }

    public function write(string $file, array $heading, iterable $rows): void
    {
        $out = $this->open($file, $heading, true);
        foreach ($rows as $row) {
            fputcsv($out, array_map(self::safe(...), $row), ',', '"', '', "\r\n");
        }
        fclose($out);
    }

    /** A name that begins like a formula must stay a name when Excel opens it. */
    public static function safe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=@\t\r]|^[+\-](?![\d\s.,()\-]+$)/', $value) ? "'".$value : $value;
    }
}
