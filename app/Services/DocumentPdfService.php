<?php

namespace App\Services;

use App\Models\Branch;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Dompdf\Frame;

class DocumentPdfService
{
    public function __construct(
        private readonly DocumentIdentityService $identity,
        private readonly SettingsService $settings,
    ) {
    }

    /**
     * Render any print view with the shared identity + settings context merged in.
     * Every printed document goes through here — one pipeline, one identity block.
     */
    public function render(string $view, array $data = [], Branch|int|null $branch = null, array|string $paper = 'a4'): PdfDocument
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return Pdf::loadView($view, array_merge([
            'identity' => $this->identity->for($branch),
            'footerText' => $this->settings->get('documents.invoice_footer_text', $branchId),
            'vatRate' => app(PricingService::class)->vatRate(),
        ], $data))->setPaper($paper);
    }

    /** 80 mm paper, in points. */
    private const SLIP = 226.77;

    /**
     * A slip for the receipt printer, exactly as long as what is on it: the first
     * pass measures (each copy is an element with class `slip`), the second prints.
     */
    public function slip(string $view, array $data = [], Branch|int|null $branch = null): PdfDocument
    {
        $length = 0.0;
        $measure = $this->render($view, $data, $branch, [0, 0, self::SLIP, 14000]); // a PDF page can be 14400 at most
        $measure->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame) use (&$length) {
            $node = $frame->get_node();
            if ($node instanceof \DOMElement && $node->getAttribute('class') === 'slip') {
                $length = max($length, $frame->get_position('y') + $frame->get_margin_height());
            }
        }]]);
        $measure->render();

        return $this->render($view, $data, $branch, [0, 0, self::SLIP, max(200, ceil($length) + 2)]);
    }
}
