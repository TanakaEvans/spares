<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerVehicle;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;

/** A small made-up shop to practise in. Only ever put into a practice business, never into a real one. */
class PracticeData
{
    private const PARTS = [
        ['PR-1001', 'Brake pads front, Toyota Hilux 2016 on', 180, 25], ['PR-1002', 'Brake pads front, VW Polo Vivo', 140, 18], ['PR-1003', 'Brake disc front, Toyota Hilux', 420, 6],
        ['PR-2001', 'Oil filter, Toyota Hilux 2.8 GD-6', 95, 40], ['PR-2002', 'Air filter, VW Polo Vivo 1.4', 85, 22], ['PR-2003', 'Fuel filter, Isuzu KB 250', 160, 12],
        ['PR-3001', 'Shock absorber front, Toyota Corolla', 390, 8], ['PR-3002', 'Tie rod end, Nissan NP200', 110, 14], ['PR-4001', 'Spark plug, set of four', 120, 30],
        ['PR-4002', 'Battery 12V 60Ah', 890, 5], ['PR-5001', 'Engine oil 15W40, 5 litres', 260, 20], ['PR-5002', 'Fan belt, Toyota Hilux 3.0', 75, 1],
    ];

    public function __construct(private readonly StockLedgerService $stock, private readonly OpeningBalanceService $opening) {}

    public function fill(): void
    {
        $branch = Branch::where('is_main_branch', true)->firstOrFail();
        $list = PriceList::where('is_default', true)->firstOrFail();
        foreach (self::PARTS as [$number, $name, $cost, $qty]) {
            $part = Part::create(['part_number' => $number, 'description' => $name, 'category_id' => PartCategory::orderBy('id')->value('id'), 'unit_id' => UnitOfMeasure::orderBy('id')->value('id'), 'is_active' => true]);
            PriceListItem::create(['price_list_id' => $list->id, 'part_id' => $part->id, 'price' => round($cost * 1.4, 2)]);
            $this->stock->post($part->id, $branch->id, 'OPENING_BALANCE', $qty, $cost, 'Practice stock', $part->id);
        }
        $this->opening->postOpeningInventory();
        Supplier::create(['supplier_number' => 'PR-S1', 'name' => 'Practice Wholesaler', 'payment_terms_days' => 30]);
        Supplier::create(['supplier_number' => 'PR-S2', 'name' => 'Practice Batteries', 'payment_terms_days' => 0]);
        Customer::create(['customer_number' => 'PR-C1', 'type' => 'business', 'name' => 'Practice Taxi Owner', 'price_list_id' => $list->id, 'payment_terms_days' => 30, 'credit_limit' => 10000]);
        $person = Customer::create(['customer_number' => 'PR-C2', 'type' => 'individual', 'name' => 'Practice Person', 'price_list_id' => $list->id, 'payment_terms_days' => 0, 'credit_limit' => 0]);
        CustomerVehicle::create(['customer_id' => $person->id, 'registration' => 'PRA 123 L', 'year' => 2018]);
    }
}
