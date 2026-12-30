<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/modules/02-sales-pos/2.14-send-documents.md */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sends', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('document_id');
            $table->string('number', 60);
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('channel', 10); // whatsapp | email | copy
            $table->string('sent_to', 150)->nullable();
            $table->text('body');
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->string('token', 40)->nullable()->unique();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('opened_at')->nullable();
            $table->unsignedInteger('times_opened')->default(0);
            $table->timestamps();
            $table->index(['kind', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sends');
    }
};
