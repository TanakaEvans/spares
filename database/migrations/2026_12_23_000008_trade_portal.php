<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/modules/02-sales-pos/2.15-trade-portal.md */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained(); // where their orders go
            $table->string('name', 120);
            $table->string('login', 150)->unique(); // email address, or the digits of a cell number
            $table->string('password')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('link_hash', 64)->nullable()->unique();
            $table->dateTime('link_until')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('signed_out_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->foreignId('portal_user_id')->nullable()->constrained('portal_users')->nullOnDelete();
            $table->boolean('from_portal')->default(false)->index(); // stays when the person is removed
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('portal_user_id');
            $table->dropColumn('from_portal');
        });
        Schema::dropIfExists('portal_users');
    }
};
