<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesDocument;
use App\Services\DocumentPdfService;
use App\Services\DocumentStampService;
use App\Services\SalesPostingService;
use Dompdf\Frame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpKits;
use Tests\TestCase;

/** A slip stays inside what an 80 mm printer can print, and is as long as what is on it. */
class SlipPaperTest extends TestCase
{
    use RefreshDatabase, SetsUpKits;

    private const DEAD_EDGE = 11.3; // 4 mm in points

    private function sale(int $lines): SalesDocument
    {
        $part = $this->stocked('WCB-12345678-AA/REAR-LH', 12345.67, 50, 500);
        $part->update(['description' => 'WHEELBEARINGKITFRONTVOLKSWAGENPOLOVIVO1400CC2010ONWARDS for Toyota Hilux double cab']);
        $invoice = app(SalesPostingService::class)->postInvoice(Customer::walkIn(), $this->north->id, array_fill(0, $lines, ['part_id' => $part->id, 'qty' => 2, 'unit_price' => 12345.67, 'discount_pct' => 10]),
            [['method' => 'cash', 'amount' => round($lines * round(round(2 * 12345.67 * 0.9, 2) * 1.15, 2), 2)]], $this->owner->id);

        return $invoice->load('lines.part', 'customer', 'payments.way', 'salesperson');
    }

    /** @return array{pages:int, height:float, left:float, right:float} */
    private function printed(string $view, array $data): array
    {
        $pdf = app(DocumentPdfService::class)->slip($view, $data, $this->north->id);
        $edges = ['left' => 999.0, 'right' => 0.0];
        $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function (Frame $frame) use (&$edges) {
            if ($frame->is_text_node() && trim($frame->get_node()->nodeValue) !== '') {
                $edges = ['left' => min($edges['left'], $frame->get_position('x')), 'right' => max($edges['right'], $frame->get_position('x') + $frame->get_margin_width())];
            }
        }]]);
        $pdf->output();
        $canvas = $pdf->getDomPDF()->getCanvas();

        return ['pages' => $canvas->get_page_count(), 'height' => $canvas->get_height()] + $edges;
    }

    private function assertOnPaper(array $slip): void
    {
        $this->assertGreaterThanOrEqual(self::DEAD_EDGE, $slip['left']);
        $this->assertLessThanOrEqual(226.77 - self::DEAD_EDGE, $slip['right']);
    }

    public function test_a_receipt_fits_the_paper_and_is_one_piece(): void
    {
        $short = $this->printed('print.sales-receipt', ['invoice' => $this->sale(1), 'copies' => 1]);
        $this->assertOnPaper($short);
        $this->assertSame(1, $short['pages']);
        $this->assertLessThan(600, $short['height']); // no blank tail

        $twice = $this->printed('print.sales-receipt', ['invoice' => $long = SalesDocument::latest('id')->first()->load('lines.part', 'customer', 'payments.way', 'salesperson'), 'copies' => 2]);
        $this->assertSame([2, $short['height']], [$twice['pages'], $twice['height']]);
    }

    public function test_a_long_receipt_is_not_cut_in_two(): void
    {
        $slip = $this->printed('print.sales-receipt', ['invoice' => $this->sale(40), 'copies' => 1]);
        $this->assertOnPaper($slip);
        $this->assertSame(1, $slip['pages']);
        $this->get(route('sales.invoices.receipt', SalesDocument::latest('id')->first()))->assertRedirect(); // only for who is signed in
        $this->actingAs($this->owner)->get(route('sales.invoices.receipt', SalesDocument::latest('id')->first()))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_fiscal_receipt_fits_the_paper(): void
    {
        $line = ['name' => 'WHEELBEARINGKITFRONTVOLKSWAGENPOLOVIVO1400CC2010ONWARDS', 'qty' => 12.5, 'price' => 12345.67, 'total' => 154320.88, 'rate' => '15.5%'];
        $f = ['reference' => 'INV-20261222-0001', 'title' => 'FISCAL TAX INVOICE', 'test' => 'TEST ONLY: NOT A REAL RECEIPT', 'number' => '1234/123456', 'day' => 365, 'serial' => 'SPARESPRO-1-0001', 'device' => 18765, 'at' => '22/12/26 23:10', 'currency' => 'USD',
            'seller' => ['name' => 'Chitungwiza Motor Spares (Private) Limited', 'tin_label' => 'TIN', 'tin' => '2000123456', 'vat' => '220123456', 'branch' => 'Main', 'address' => '12 Kaguvi Street, Harare', 'email' => 'accounts.department@chitungwizamotorspares.example.co.zw', 'phone' => '0772000000'],
            'buyer' => ['name' => 'A customer', 'tin' => '2000000001', 'vat' => '220000001'], 'original' => null, 'lines' => array_fill(0, 30, $line), 'items' => 375, 'total' => 4629626.4, 'payments' => [['name' => 'Cash', 'amount' => 4629626.4]],
            'taxes' => [['rate' => '15.5%', 'net' => 4008334.55, 'vat' => 621291.85, 'gross' => 4629626.4]], 'note' => null, 'qr' => DocumentStampService::qr('https://x.test/1'), 'code' => '4C8B-E276-6333-0417', 'check_at' => 'https://fdmstest.example.co.zw'];
        $slip = $this->printed('print.fiscal-receipt', ['f' => $f, 'copies' => 1]);
        $this->assertOnPaper($slip);
        $this->assertSame(1, $slip['pages']);
    }
}
