<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Figures worked out every night from the stock ledger (docs/modules/01-inventory-management/1.11-stock-health.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_health', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->decimal('qty', 12, 2);
            $table->decimal('value', 15, 2);
            $table->decimal('sold', 12, 2);
            $table->decimal('per_day', 12, 4);
            $table->decimal('profit', 15, 2);
            $table->unsignedInteger('days_left')->nullable(); // null = it does not sell
            $table->date('last_sold_on')->nullable();
            $table->string('state', 10)->nullable(); // little | slow | dead | much
            $table->char('grade', 1)->default('C');
            $table->decimal('spare_qty', 12, 2)->default(0);
            $table->decimal('spare_value', 15, 2)->default(0);
            $table->dateTime('worked_at');

            $table->unique(['branch_id', 'part_id']);
            $table->index(['state', 'branch_id', 'spare_value']);
            $table->index(['grade', 'branch_id', 'profit']);
            $table->index('worked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_health');
    }
};
