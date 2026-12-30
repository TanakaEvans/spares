<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Part;
use App\Models\User;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockListFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_lists_filter_and_download(): void
    {
        $this->seed();
        $branch = Branch::first();
        $part = Part::factory()->create(['part_number' => '00123']);
        app(StockLedgerService::class)->post($part->id, $branch, 'OPENING_BALANCE', 4, 5, 'DataImport', 1);
        $user = User::first();
        $user->forceFill(['password_changed_at' => now()])->save();
        $this->actingAs($user);

        $all = ['state' => 'in', 'category_id' => $part->category_id, 'qty_min' => 1, 'still_days' => 30];
        $this->get(route('inventory.stock.index', $all))->assertOk()->assertSee('00123');
        $this->get(route('inventory.stock.index', ['state' => 'out']))->assertOk()->assertDontSee('00123');

        foreach (['inventory.stock.export', 'inventory.movements.index', 'inventory.reconciliation.index'] as $route) {
            foreach (['xlsx', 'pdf', 'csv'] as $format) {
                $this->get(route($route, ['format' => $format]))->assertOk();
            }
        }
        $this->get(route('inventory.movements.index', ['way' => 'in', 'brand_id' => 999]))->assertOk();
        $this->get(route('inventory.reconciliation.index'))->assertOk()->assertSee('00123');
        $this->get(route('inventory.reconciliation.index', ['show' => 'problems']))->assertOk();

        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $this->get(route('inventory.stock.export', ['format' => 'xlsx']))->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();
        $this->assertSame('00123', $sheet->getCell('A2')->getValue());
        $this->assertEquals(4, $sheet->getCell('E2')->getValue());
        unlink($file);
    }
}
