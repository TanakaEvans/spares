<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/modules/07-finance-accounts/7.13-cashier-shifts.md */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('till_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->constrained('auth_users');
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->decimal('left_in_drawer', 15, 2)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'user_id', 'closed_at']);
            $table->index('opened_at');
        });
        Schema::create('till_shift_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('till_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gl_account_id')->constrained('gl_accounts');
            $table->decimal('opened', 15, 2)->default(0);
            $table->decimal('expected', 15, 2)->nullable();
            $table->decimal('counted', 15, 2)->nullable();
            $table->decimal('over', 15, 2)->default(0); // below nothing = short; this much is in the books
            $table->timestamps();
            $table->unique(['till_shift_id', 'gl_account_id']);
        });
        Schema::create('till_drops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('till_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gl_account_id')->constrained('gl_accounts');
            $table->decimal('amount', 15, 2);
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('gl_journals', fn (Blueprint $table) => $table->foreignId('till_shift_id')->nullable()->constrained());
        Schema::table('cash_movements', fn (Blueprint $table) => $table->foreignId('till_shift_id')->nullable()->constrained());
    }

    public function down(): void
    {
        Schema::table('cash_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('till_shift_id'));
        Schema::table('gl_journals', fn (Blueprint $table) => $table->dropConstrainedForeignId('till_shift_id'));
        Schema::dropIfExists('till_drops');
        Schema::dropIfExists('till_shift_counts');
        Schema::dropIfExists('till_shifts');
    }
};
