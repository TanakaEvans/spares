<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Part;
use App\Models\StockLedgerEntry;
use App\Services\StockLedgerService;
use App\Services\StockMovementService;
use App\Services\StockReconciliation;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class StockReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();
        (new ChartOfAccountsSeeder)->run();
        (new FinancialPeriodSeeder)->run();
        (new NumberSequenceSeeder)->run();
        $this->branch = Branch::factory()->create();
        $this->part = Part::factory()->create(['part_number' => 'Z762']);
        app(StockLedgerService::class)->post($this->part->id, $this->branch, 'OPENING_BALANCE', 10, 5, 'Test', 1);
        app(StockMovementService::class)->postAdjustment($this->branch->id, 'damaged', [['part_id' => $this->part->id, 'direction' => 'out', 'qty' => 3]]);
    }

    public function test_honest_stock_agrees_and_rolls_forward(): void
    {
        $service = app(StockReconciliation::class);

        $this->assertCount(0, $service->problems());
        $row = $service->rollForward(now()->toDateString(), now()->toDateString())->first();
        $this->assertSame([0.0, 10.0, -3.0, 7.0], array_map('floatval', [$row->opening, $row->received, $row->corrected, $row->closing]));
    }

    public function test_a_movement_without_its_document_is_found(): void
    {
        app(StockLedgerService::class)->post($this->part->id, $this->branch, 'ADJUSTMENT_OUT', 1, null, \App\Models\StockAdjustment::class, 999);

        $problems = app(StockReconciliation::class)->problems();

        $this->assertSame(['Correction and stock differ'], $problems->pluck('check')->all());
        $this->assertSame(-1.0, $problems[0]['found']);
    }

    public function test_a_line_taken_out_of_the_history_is_found(): void
    {
        DB::table('stock_ledger')->where('transaction_type', 'OPENING_BALANCE')->delete();

        $checks = app(StockReconciliation::class)->problems()->pluck('check');

        $this->assertContains('The history was changed or a line is missing', $checks);
        $this->assertContains('The quantity on hand is not the sum of its history', $checks);
    }

    public function test_the_history_cannot_be_edited(): void
    {
        $this->expectException(LogicException::class);
        StockLedgerEntry::first()->update(['qty' => 100]);
    }
}
