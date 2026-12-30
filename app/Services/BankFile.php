<?php

namespace App\Services;

use App\Exceptions\BankFileException;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Reads a statement as banks give it: OFX, or a sheet whose columns somebody
 * pointed out. Knows nothing about our books.
 *
 * A statement: ['lines' => [['date','words','amount','id'?]], 'balance' => ?float, 'on' => ?string, 'account' => ?string, 'left_out' => int]
 */
class BankFile
{
    public const COLUMNS = ['date' => 'Date', 'words' => 'What it says', 'amount' => 'Money in or out', 'in' => 'Money in', 'out' => 'Money out', 'side' => 'In or out (Dr/Cr)', 'balance' => 'Balance'];

    public const DATES = ['Y-m-d' => '2026-12-31', 'd/m/Y' => '31/12/2026', 'm/d/Y' => '12/31/2026', 'd M Y' => '31 Dec 2026', 'Ymd' => '20261231', 'd/m/y' => '31/12/26'];

    private const MOST = 20000;

    public function isOfx(string $text): bool
    {
        return stripos(substr($text, 0, 4000), '<OFX>') !== false;
    }

    public function utf8(string $text): string
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            return mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        }

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    public function ofx(string $text): array
    {
        $tag = fn (string $in, string $name) => preg_match("/<{$name}>([^<\r\n]*)/i", $in, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES)) : null;
        $day = fn (?string $d) => $d && preg_match('/^\d{8}/', $d) ? $this->date(substr($d, 0, 8), 'Ymd') : null;
        preg_match_all('/<STMTTRN>(.*?)(?=<\/STMTTRN>|<STMTTRN>|<\/BANKTRANLIST>)/is', $text, $found);
        $lines = [];
        $left = 0;
        foreach ($found[1] as $one) {
            $date = $day($tag($one, 'DTPOSTED'));
            $amount = $this->amount($tag($one, 'TRNAMT'));
            if (! $date || ! $amount) {
                $left++;

                continue;
            }
            $words = collect([$tag($one, 'NAME'), $tag($one, 'MEMO'), $tag($one, 'CHECKNUM')])->filter()->unique()->join(' ');
            $lines[] = ['date' => $date, 'amount' => $amount, 'words' => $this->words($words ?: ($tag($one, 'TRNTYPE') ?? '')), 'id' => $tag($one, 'FITID')];
        }
        $end = preg_match('/<LEDGERBAL>(.*?)(?=<\/LEDGERBAL>|<AVAILBAL>|<\/STMTRS>)/is', $text, $m) ? $m[1] : '';

        return $this->whole($lines, $end !== '' ? $this->amount($tag($end, 'BALAMT')) : null, $day($tag($end, 'DTASOF')), $tag($text, 'ACCTID'), $left);
    }

    /** @return list<list<string>> */
    public function rows(string $text): array
    {
        $first = implode("\n", array_slice(preg_split('/\r\n|\r|\n/', $text), 0, 15));
        $comma = collect([',', ';', "\t", '|'])->sortByDesc(fn ($c) => substr_count($first, $c))->first();
        $in = fopen('php://temp', 'r+');
        fwrite($in, str_replace(["\r\n", "\r"], "\n", $text));
        rewind($in);
        $rows = [];
        while (($row = fgetcsv($in, null, $comma, '"', '')) !== false) {
            $row = array_map(fn ($c) => trim((string) $c), $row);
            if (implode('', $row) !== '') {
                $rows[] = $row;
            }
            if (count($rows) > self::MOST) {
                throw new BankFileException('This file is too long. Ask the bank for a shorter time.');
            }
        }
        fclose($in);

        return $rows;
    }

    /** The line with the names of the columns, or null. */
    public function heading(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 25, true) as $i => $row) {
            $all = strtolower(implode('|', $row));
            if (str_contains($all, 'date') && preg_match('/amount|debit|credit|balance|money|withdraw|deposit|value/', $all) && ! preg_match('/\d[.,]\d\d(\||$)/', $all)) {
                return $i;
            }
        }

        return null;
    }

    /** Two files with the same signature have the same columns. */
    public function signature(array $rows): string
    {
        $at = $this->heading($rows);

        return $at === null ? 'none:'.collect($rows)->countBy(fn ($r) => count($r))->sortDesc()->keys()->first() : strtolower(implode('|', $rows[$at]));
    }

    /** @return array{columns:array<int,?string>,dates:string} */
    public function guess(array $rows): array
    {
        $at = $this->heading($rows);
        $names = $at === null ? [] : array_map('strtolower', $rows[$at]);
        $data = array_slice($rows, $at === null ? 0 : $at + 1);
        $wide = max(array_map('count', $rows ?: [[]]));
        $columns = array_fill(0, $wide, null);
        $take = function (string $what, string $look, string $not = '/^$/') use (&$columns, $names) {
            foreach ($names as $i => $name) {
                if ($columns[$i] === null && preg_match($look, $name) && ! preg_match($not, $name)) {
                    $columns[$i] = $what;

                    return true;
                }
            }

            return false;
        };
        $take('date', '/date/', '/value|effective/') || $take('date', '/date/');
        $take('balance', '/balance/');
        $take('in', '/credit|money in|deposit|paid in/', '/indicator|debit/');
        $take('out', '/debit|money out|withdraw|paid out/', '/indicator|credit/');
        if (! in_array('in', $columns, true) || ! in_array('out', $columns, true)) {
            $columns = array_map(fn ($c) => in_array($c, ['in', 'out'], true) ? null : $c, $columns);
            $take('amount', '/amount|value/', '/date|balance/');
            $take('side', '/indicator|dr.?cr|^type$/');
        }
        foreach (['/description|narrat|detail|particular|statement/', '/reference|memo|payee|beneficiary/'] as $look) {
            $take('words', $look, '/date/');
        }
        if ($at === null && $data !== []) { // no names: look at what is in the columns
            foreach (array_keys($columns) as $i) {
                $cells = array_values(array_filter(array_map(fn ($r) => $r[$i] ?? '', array_slice($data, 0, 60)), fn ($c) => $c !== ''));
                if ($cells === []) {
                    continue;
                }
                if (! in_array('date', $columns, true) && $this->dates($cells)) {
                    $columns[$i] = 'date';
                } elseif (count(array_filter($cells, fn ($c) => $this->amount($c) !== null)) >= count($cells) * 0.9) {
                    $columns[$i] = in_array('amount', $columns, true) ? (in_array('balance', $columns, true) ? null : 'balance') : 'amount';
                } elseif (count(array_filter($columns, fn ($c) => $c === 'words')) < 2) {
                    $columns[$i] = 'words';
                }
            }
        }
        $date = array_search('date', $columns, true);

        return ['columns' => $columns, 'dates' => $date === false ? 'd/m/Y' : ($this->dates(array_map(fn ($r) => $r[$date] ?? '', $data)) ?? 'd/m/Y')];
    }

    /** @param array{columns:array<int,?string>,dates:string} $map */
    public function sheet(array $rows, array $map): array
    {
        $of = fn (string $what) => array_keys($map['columns'], $what, true);
        $date = $of('date')[0] ?? null;
        $one = $of('amount')[0] ?? null;
        $in = $of('in')[0] ?? null;
        $out = $of('out')[0] ?? null;
        $side = $of('side')[0] ?? null;
        $balance = $of('balance')[0] ?? null;
        if ($date === null) {
            throw new BankFileException('Say which column is the date.', 'columns');
        }
        if ($one === null && ($in === null || $out === null)) {
            throw new BankFileException('Say which column is the money: one column, or one for in and one for out.', 'columns');
        }
        $lines = $balances = [];
        $left = 0;
        foreach (array_slice($rows, ($this->heading($rows) ?? -1) + 1) as $row) {
            $day = $this->date($row[$date] ?? '', $map['dates']);
            if ($one !== null) {
                $amount = $this->amount($row[$one] ?? '');
                if ($side !== null && $amount !== null && preg_match('/^\s*(d|out|-)/i', $row[$side] ?? '')) {
                    $amount = -abs($amount);
                }
            } else {
                $amount = round(abs((float) $this->amount($row[$in] ?? '')) - abs((float) $this->amount($row[$out] ?? '')), 2);
            }
            if (! $day || ! $amount) {
                $left++;

                continue;
            }
            $lines[] = ['date' => $day, 'amount' => $amount, 'words' => $this->words(implode(' ', array_unique(array_filter(array_map(fn ($i) => $row[$i] ?? '', $of('words')))))), 'id' => null];
            $balances[] = $balance === null ? null : $this->amount($row[$balance] ?? '');
        }
        if ($lines === []) {
            throw new BankFileException('No line with a date and an amount was found. Look at the columns and how the date is written.', 'columns');
        }
        $last = $this->newestFirst($lines, $balances) ? 0 : count($lines) - 1;

        return $this->whole($lines, $balances[$last], $lines[$last]['date'], null, $left);
    }

    /** Which way of writing dates fits all of these? Day first when both could be. */
    public function dates(array $cells): ?string
    {
        $cells = array_slice(array_values(array_filter($cells, fn ($c) => preg_match('/\d/', $c))), 0, 500);
        $fits = fn (string $way) => count(array_filter($cells, fn ($c) => $this->date($c, $way) !== null));
        $best = collect(array_keys(self::DATES))->sortByDesc($fits)->first(); // the first of equals stays first

        return $cells !== [] && $fits($best) >= count($cells) * 0.8 ? $best : null;
    }

    public function date(string $text, string $way): ?string
    {
        $text = trim(preg_replace('/[T ]\d{1,2}:\d{2}.*$/', '', trim($text)));
        if (preg_match('/^\d{5}(\.\d+)?$/', $text)) { // a day as Excel keeps it
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $text)->toDateString();
        }
        $text = $way === 'Ymd' ? $text : preg_replace('/[\/\-. ]+/', '-', $text);
        $d = DateTimeImmutable::createFromFormat('!'.($way === 'Ymd' ? $way : str_replace(['/', ' '], '-', $way)), $text);
        $wrong = DateTimeImmutable::getLastErrors();
        if (! $d || ($wrong && $wrong['warning_count'] + $wrong['error_count'] > 0) || (int) $d->format('Y') < 1990 || (int) $d->format('Y') > 2100) {
            return null;
        }

        return $d->format('Y-m-d');
    }

    /** "1 234,56-", "(1,234.56)", "R 12.00 Dr": what it is worth, or null when it is not an amount. */
    public function amount(?string $text): ?float
    {
        $text = trim(str_replace(["\u{a0}", "\u{202f}", "\u{2212}", "'"], [' ', ' ', '-', ''], (string) $text));
        if (! preg_match('/^(?<a>[-+(]?)\s*(?<c>[A-Za-z]{0,3}\$?)\s*(?<b>[-+]?)\s*(?<n>\d[\d ,.]*|[.,]\d+)\s*(?<d>\)|-|\+|dr|cr|db)?\.?$/i', $text, $m) || ($m['c'] !== '' && preg_match('/^0\d/', $m['n']))) { // INV-0012 is a number of something
            return null;
        }
        $n = str_replace(' ', '', $m['n']);
        $dot = max(strrpos($n, '.') === false ? -1 : strrpos($n, '.'), strrpos($n, ',') === false ? -1 : strrpos($n, ','));
        // The last mark is the cents, unless three figures follow it and it is a comma or comes more than once.
        if ($dot >= 0 && strlen($n) - $dot - 1 === 3 && ($n[$dot] === ',' || substr_count($n, $n[$dot]) > 1)) {
            $dot = -1;
        }
        $whole = preg_replace('/[.,]/', '', $dot < 0 ? $n : substr($n, 0, $dot));
        $value = round((float) ($whole.'.'.($dot < 0 ? '0' : substr($n, $dot + 1))), 2);
        $end = strtolower($m['d'] ?? '');

        return in_array('-', [$m['a'], $m['b'], $end], true) || $m['a'] === '(' || in_array($end, ['dr', 'db'], true) ? -$value : $value;
    }

    private function words(string $text): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', $text)), 197) ?: 'No words';
    }

    private function newestFirst(array $lines, array $balances): bool
    {
        $a = $lines[0]['date'];
        $b = end($lines)['date'];
        if ($a !== $b) {
            return $a > $b;
        }
        for ($i = 1; $i < count($lines); $i++) { // one day only: the balances tell
            if ($balances[$i] !== null && $balances[$i - 1] !== null) {
                return abs($balances[$i - 1] + $lines[$i]['amount'] - $balances[$i]) > 0.004;
            }
        }

        return false;
    }

    private function whole(array $lines, ?float $balance, ?string $on, ?string $account, int $left): array
    {
        if ($lines === []) {
            throw new BankFileException('There is no payment in this file.');
        }
        $last = max(array_column($lines, 'date'));

        return ['lines' => $lines, 'balance' => $balance, 'on' => $balance === null ? $last : max($on ?? $last, $last), 'account' => $account, 'left_out' => $left];
    }
}
