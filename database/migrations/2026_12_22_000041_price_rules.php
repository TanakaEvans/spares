<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Selling prices worked out from the cost, by rule (docs/modules/02-sales-pos/2.13-price-rules.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('position')->default(0); // the first that fits decides
            $table->foreignId('category_id')->nullable()->constrained('part_categories')->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('part_brands')->cascadeOnDelete();
            $table->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->decimal('cost_from', 15, 2)->nullable(); // included
            $table->decimal('cost_to', 15, 2)->nullable(); // not included
            $table->decimal('markup_pct', 8, 2);
            $table->decimal('min_markup_pct', 8, 2)->nullable();
            $table->string('rounding', 10)->default('none');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_rules');
    }
};
