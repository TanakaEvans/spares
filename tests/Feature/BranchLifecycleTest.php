<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Services\FeatureService;
use App\Services\SettingsService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Open a branch on one page; close it only when nothing is left behind. */
class BranchLifecycleTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    public function test_a_new_branch_copies_the_rules_and_takes_its_people(): void
    {
        app(SettingsService::class)->set('sales.default_markup_pct', 55, $this->south);
        $cashier = $this->person('Cashier');
        $this->actingAs($this->owner)->get(route('admin.branches.create'))->assertOk();
        $this->post(route('admin.branches.store'), ['name' => 'East shop', 'phone' => '011', 'does' => 'spares', 'copy_from' => $this->south->id, 'people' => [$cashier->id]])->assertSessionHasNoErrors();

        $east = Branch::where('name', 'East shop')->sole();
        $this->assertEquals(55, app(SettingsService::class)->get('sales.default_markup_pct', $east));
        $this->assertTrue($cashier->branches()->where('branches.id', $east->id)->exists());
        $this->assertFalse(app(FeatureService::class)->enabled('workshop', $east));
        $this->assertTrue(app(FeatureService::class)->enabled('workshop', $this->north));
        $this->assertNotEmpty($east->code);
    }

    public function test_a_branch_with_stock_cannot_close_and_an_empty_one_can(): void
    {
        $this->actingAs($this->owner)->patch(route('admin.branches.toggle-status', $this->south));
        $this->assertSame('active', $this->south->fresh()->status);
        $this->get(route('admin.branches.show', $this->south))->assertOk()->assertInertia(fn ($p) => $p->where('unfinished.0.what', 'parts still in stock')->where('unfinished.0.count', 1));

        app(StockLedgerService::class)->post($this->part->id, $this->south, 'ADJUSTMENT_OUT', 50, 40, 'Test', 2);
        $this->patch(route('admin.branches.toggle-status', $this->south))->assertSessionHas('success');
        $this->assertSame('inactive', $this->south->fresh()->status);
        $this->patch(route('admin.branches.toggle-status', $this->south));
        $this->assertSame('active', $this->south->fresh()->status);
    }

    public function test_the_main_branch_cannot_close_until_another_is_main(): void
    {
        $this->actingAs($this->owner)->patch(route('admin.branches.toggle-status', $this->north));
        $this->assertSame('active', $this->north->fresh()->status);
        $this->post(route('admin.branches.main', $this->south))->assertSessionHas('success');
        $this->assertSame([$this->south->id], Branch::where('is_main_branch', true)->pluck('id')->all());
    }
}
