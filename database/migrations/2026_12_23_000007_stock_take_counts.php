<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/modules/01-inventory-management/1.12-phone.md */
return new class extends Migration
{
    public function up(): void
    {
        // The moment what-should-be-there was read; empty: when the count began.
        Schema::table('stock_take_lines', fn (Blueprint $table) => $table->dateTime('system_at')->nullable()->after('system_qty'));
        Schema::create('stock_take_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_id')->constrained('stock_take_lines')->cascadeOnDelete();
            $table->string('shelf', 40)->nullable(); // empty: the part as a whole
            $table->decimal('qty', 10, 2);
            $table->decimal('on_hand', 10, 2); // what the system had at that moment
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->string('key', 40)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_take_counts');
        Schema::table('stock_take_lines', fn (Blueprint $table) => $table->dropColumn('system_at'));
    }
};
