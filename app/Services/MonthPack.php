<?php

namespace App\Services;

use App\Models\GlAccount;
use Illuminate\Support\Facades\File;
use ZipArchive;

/** The end of the month for the accountant: one PDF to read, and everything in it as sheets. */
class MonthPack
{
    public function __construct(private readonly LedgerReportService $reports, private readonly BalancesAt $at, private readonly AccountantFiles $files, private readonly VatReturnService $vat, private readonly FeatureService $features, private readonly DocumentPdfService $pdf) {}

    /** @return array the figures of the PDF */
    public function figures(string $from, string $to): array
    {
        return ['from' => $from, 'to' => $to, 'profit' => $this->reports->incomeStatement($from, $to), 'balance' => $this->reports->balanceSheet($to), 'trial' => $this->reports->trialBalance($to),
            'vat' => $this->features->enabled('money.vat') ? $this->vat->compute($from, $to) : null, 'owed' => $this->at->customers($to), 'owing' => $this->at->suppliers($to)];
    }

    /** @return string the path of the ZIP; the caller deletes it */
    public function build(string $from, string $to): string
    {
        $dir = storage_path('app/private/month-pack-'.uniqid());
        File::ensureDirectoryExists($dir);
        try {
            $this->write($dir, $from, $to);

            $zip = new ZipArchive;
            $zip->open($path = "{$dir}.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach (File::files($dir) as $file) {
                $zip->addFile($file->getPathname(), $file->getFilename());
            }
            $zip->close();

            return $path;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** Writes the files of the pack in this folder. */
    public function write(string $dir, string $from, string $to): void
    {
        $f = $this->figures($from, $to);
        File::put("{$dir}/1 Reports.pdf", $this->pdf->render('print.month-pack', $f)->output());
        $sheet = fn (string $name, array $heading, iterable $rows) => $this->files->write("{$dir}/{$name}.csv", $heading, $rows);
        $n = fn (float $v) => number_format($v, 2, '.', '');
        $part = fn (string $what, array $lines) => array_map(fn ($l) => [$what, $l['account_code'], $l['name'], $n($l['amount'])], $lines);
        $sheet('2 Profit and loss', ['Part', 'Account', 'Name', 'Amount'], [...$part('Income', $f['profit']['revenue']), ...$part('Costs', $f['profit']['expenses']), ['Profit', '', '', $n($f['profit']['net_profit'])]]);
        $sheet('3 Balance sheet', ['Part', 'Account', 'Name', 'Amount'], [...$part('What we have', $f['balance']['assets']), ...$part('What we owe', $f['balance']['liabilities']), ...$part("Owner's part", $f['balance']['equity']), ["Owner's part", '', 'Profit up to now', $n($f['balance']['retained_current_year'])]]);
        $sheet('4 Trial balance', ['Account', 'Name', 'Debit', 'Credit'], [...array_map(fn ($r) => [$r['account_code'], $r['name'], $n($r['debit']), $n($r['credit'])], $f['trial']['rows']), ['', 'Total', $n($f['trial']['total_debit']), $n($f['trial']['total_credit'])]]);
        if ($f['vat']) {
            $sheet('5 VAT', ['What', 'Rate %', 'Before VAT', 'VAT'], [...array_map(fn ($s) => ["Sales, {$s['type']}", $s['rate'], $n($s['excl']), $n($s['vat'])], $f['vat']['sales']), ['Other VAT on sales', '', '', $n($f['vat']['other_output'])], ['VAT on what we bought', '', '', $n(-$f['vat']['input_vat'])], ['To pay', '', '', $n($f['vat']['net_payable'])]]);
        }
        foreach (['6 Who owes us' => $f['owed'], '7 Whom we owe' => $f['owing']] as $name => $aged) {
            $sheet($name, ['Number', 'Name', 'Not due yet', '1-30 days late', '31-60 days late', 'More than 60 days late', 'Total'], [...array_map(fn ($r) => [$r['number'], $r['name'], $n($r['current']), $n($r['b30']), $n($r['b60']), $n($r['b90']), $n($r['total'])], $aged['rows']), ['', 'Total', ...array_map($n, array_values($aged['totals']))]]);
        }
        rename($this->files->journals('plain', $from, $to, false), "{$dir}/8 Journals.csv");
        $sheet('9 Accounts', ['Account', 'Name', 'Kind', "Accountant's number"], GlAccount::orderBy('account_code')->get()->map(fn ($a) => [$a->account_code, $a->name, $a->type, $a->export_code ?? '']));
    }
}
