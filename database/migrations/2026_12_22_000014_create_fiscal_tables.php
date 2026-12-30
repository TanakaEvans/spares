<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fiscal receipts (docs/product/15-fiscalisation.md). Receipts are only ever added; only the answer of the tax office is written to them later. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->unique()->constrained()->restrictOnDelete();
            $t->string('country', 2);
            $t->unsignedBigInteger('device_no');
            $t->string('serial_no', 20);
            $t->boolean('live')->default(false);
            $t->text('private_key');
            $t->text('certificate')->nullable();
            $t->date('certificate_until')->nullable();
            $t->json('config')->nullable();
            $t->dateTime('config_at')->nullable();
            $t->date('starts_on')->nullable();
            $t->unsignedBigInteger('last_global_no')->default(0);
            $t->string('stopped_because')->nullable();
            $t->string('problem')->nullable();
            $t->unsignedSmallInteger('tries')->default(0);
            $t->dateTime('next_try_at')->nullable();
            $t->timestamps();
            $t->unique(['device_no', 'live']);
        });

        Schema::create('fiscal_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fiscal_device_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('day_no');
            $t->dateTime('opened_at');
            $t->dateTime('open_sent_at')->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->json('closing')->nullable();
            $t->dateTime('close_sent_at')->nullable();
            $t->dateTime('accepted_at')->nullable();
            $t->json('answer')->nullable();
            $t->timestamps();
            $t->unique(['fiscal_device_id', 'day_no']);
        });

        Schema::create('fiscal_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fiscal_device_id')->constrained()->restrictOnDelete();
            $t->foreignId('fiscal_day_id')->constrained()->restrictOnDelete();
            $t->foreignId('original_id')->nullable()->constrained('fiscal_receipts')->restrictOnDelete();
            $t->nullableMorphs('document');
            $t->string('type', 20);
            $t->unsignedInteger('counter');
            $t->unsignedBigInteger('global_no');
            $t->string('invoice_no', 50);
            $t->string('currency', 3);
            $t->decimal('total', 15, 2);
            $t->dateTime('sealed_at');
            $t->json('message');
            $t->string('hash', 60);
            $t->text('signature');
            $t->string('qr_url', 255);
            $t->string('qr_code', 30);
            $t->dateTime('sent_at')->nullable();
            $t->unsignedBigInteger('answer_no')->nullable();
            $t->json('answer')->nullable();
            $t->timestamps();
            $t->unique(['fiscal_device_id', 'global_no']);
            $t->unique(['fiscal_day_id', 'counter']);
            $t->unique(['fiscal_device_id', 'invoice_no']);
        });

        Schema::create('fiscal_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fiscal_device_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fiscal_receipt_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('step', 20);
            $t->boolean('ok');
            $t->string('said', 500)->nullable();
            $t->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['fiscal_messages', 'fiscal_receipts', 'fiscal_days', 'fiscal_devices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
