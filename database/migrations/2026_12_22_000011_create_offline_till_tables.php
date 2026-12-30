<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Selling without internet (docs/product/13-selling-offline.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->string('name', 60);
            $table->string('code', 10)->unique();
            $table->string('secret', 64);
            $table->unsignedInteger('last_number')->default(0);
            $table->unsignedInteger('waiting')->default(0); // sales it said it still has to send
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('registered_by')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('offline_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('till_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->string('sale_key', 40)->unique();
            $table->string('number', 40);
            $table->dateTime('sold_at');
            $table->decimal('total', 15, 2);
            $table->json('payload');
            $table->string('status', 12)->default('received'); // received | saved | stopped
            $table->foreignId('document_id')->nullable()->constrained('sales_documents');
            $table->json('remarks')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->unsignedBigInteger('checked_by')->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });

        Schema::table('sales_documents', function (Blueprint $table) {
            $table->string('sale_key', 40)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropUnique(['sale_key']);
            $table->dropColumn('sale_key');
        });
        Schema::dropIfExists('offline_sales');
        Schema::dropIfExists('tills');
    }
};
