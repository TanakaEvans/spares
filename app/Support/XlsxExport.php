<?php

namespace App\Support;

use App\Http\Middleware\HideCost;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A list as a real Excel file. Amounts go in as numbers so they can be added up;
 * everything else as text, so a part number keeps its zeros and nothing is read as a formula.
 */
class XlsxExport
{
    /** @param  iterable<int,array<int,mixed>>  $rows */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        [$headers, $rows] = HideCost::columns($headers, $rows);

        return response()->streamDownload(function () use ($headers, $rows) {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet();
            $write = function (int $row, array $values) use ($sheet) {
                foreach (array_values($values) as $i => $value) {
                    $number = is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?\d+\.\d{2}$/', $value));
                    $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).$row, $number ? $value : (string) $value, $number ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            };
            $write(1, $headers);
            $at = 1;
            foreach ($rows as $row) {
                $write(++$at, $row);
            }
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            $sheet->freezePane('A2');
            foreach (range(1, max(1, count($headers))) as $i) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
            }
            (new Xlsx($book))->save('php://output');
        }, "{$filename}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
    }
}
