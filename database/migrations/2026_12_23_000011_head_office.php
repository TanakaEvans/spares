<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One store supplies the others, prices from a day, franchise fees (docs/modules/01-inventory-management/1.13-head-office.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->foreignId('supplied_by_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('price_list_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $t->decimal('royalty_pct', 5, 2)->nullable();
        });
        Schema::create('delivery_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches');
            $t->string('status', 20)->default('open'); // open, left, cancelled
            $t->string('driver', 100)->nullable();
            $t->string('notes', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->dateTime('left_at')->nullable();
            $t->timestamps();
            $t->index(['branch_id', 'status']);
        });
        Schema::table('stock_transfers', fn (Blueprint $t) => $t->foreignId('run_id')->nullable()->constrained('delivery_runs'));
        Schema::create('planned_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $t->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $t->decimal('price', 15, 2);
            $t->date('from_day');
            $t->dateTime('applied_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['price_list_id', 'part_id', 'from_day']);
            $t->index(['applied_at', 'from_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planned_prices');
        Schema::table('stock_transfers', fn (Blueprint $t) => $t->dropConstrainedForeignId('run_id'));
        Schema::dropIfExists('delivery_runs');
        Schema::table('branches', function (Blueprint $t) {
            $t->dropConstrainedForeignId('supplied_by_id');
            $t->dropConstrainedForeignId('price_list_id');
            $t->dropColumn('royalty_pct');
        });
    }
};
