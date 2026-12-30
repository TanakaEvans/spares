<?php

namespace App\Support;

use App\Http\Middleware\HideCost;
use App\Services\Background;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * One entry point for list-screen exports: `?format=pdf` renders a branded
 * list PDF, `?format=xlsx` an Excel file, anything else streams a CSV. Keeps every "Export" button consistent.
 */
class ListExport
{
    /**
     * @param  array<int,string>  $headers
     * @param  iterable<int,array<int,mixed>>  $rows
     */
    public static function respond(Request $request, string $filename, string $title, array $headers, iterable $rows): HttpResponse
    {
        if ($request->query('format') === 'pdf') {
            $rows = $rows instanceof ListRows ? $rows->atMost(ListRows::AT_ONCE) : $rows;
            [$headers, $rows] = HideCost::columns($headers, $rows);

            return app(DocumentPdfService::class)->render('print.list', [
                'title' => $title,
                'headers' => $headers,
                'rows' => is_array($rows) ? $rows : iterator_to_array($rows instanceof \IteratorAggregate ? $rows->getIterator() : $rows, false),
                'generatedAt' => now()->format('d M Y H:i'),
            ])->stream("{$filename}.pdf");
        }

        if ($request->query('format') === 'xlsx' && ! ($rows instanceof ListRows && $rows->count() > ListRows::AT_ONCE)) {
            return XlsxExport::download($filename, $headers, $rows);
        }

        if ($rows instanceof ListRows && $rows->count() > ListRows::AT_ONCE && ($later = app(Background::class)->later($request, $title))) {
            return $later;
        }

        return CsvExport::download($filename, $headers, $rows);
    }
}
