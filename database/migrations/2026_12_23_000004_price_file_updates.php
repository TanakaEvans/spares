<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/modules/06-supplier-management/6.6-price-file-updates.md */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_price_lists', function (Blueprint $table) {
            $table->foreignId('replaces_id')->nullable()->constrained('supplier_price_lists')->nullOnDelete();
            $table->dateTime('used_at')->nullable();
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('double_count')->default(0);
        });
        Schema::table('supplier_price_list_items', fn (Blueprint $table) => $table->boolean('carried')->default(false));
        Schema::create('price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->string('kind', 10); // cost | price
            $table->foreignId('price_list_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->decimal('old', 15, 4)->nullable();
            $table->decimal('new', 15, 4)->nullable(); // empty: the price was taken away
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['part_id', 'kind', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_changes');
        Schema::table('supplier_price_list_items', fn (Blueprint $table) => $table->dropColumn('carried'));
        Schema::table('supplier_price_lists', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaces_id');
            $table->dropColumn(['used_at', 'skipped_count', 'double_count']);
        });
    }
};
