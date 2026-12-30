<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Some switches start off. A business that already uses the feature keeps it. */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'sales.deliveries' => 'delivery_notes', 'sales.loyalty' => 'loyalty_entries', 'buy.imports' => 'import_shipments',
            'stock.serials' => 'serial_numbers', 'stock.multi_branch' => 'stock_transfers',
        ] as $feature => $table) {
            if (DB::table($table)->exists()) {
                DB::table('settings')->updateOrInsert(['key' => "feature.{$feature}", 'branch_id' => null],
                    ['value' => '1', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'like', 'feature.%')->delete();
    }
};
