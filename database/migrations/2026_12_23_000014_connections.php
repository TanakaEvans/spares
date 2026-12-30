<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Keys for other programs, messages to them, and files on a schedule (10.16). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('starts_with', 12);
            $t->char('hash', 64)->unique();
            $t->json('scopes');
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->json('branch_ids')->nullable();
            $t->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $t->unsignedInteger('per_minute')->default(120);
            $t->date('last_day')->nullable();
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('stopped_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('api_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_key_id')->constrained('api_keys')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('calls')->default(0);
            $t->unsignedInteger('refused')->default(0);
            $t->unique(['api_key_id', 'day']);
        });
        Schema::create('api_answers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_key_id')->constrained('api_keys')->cascadeOnDelete();
            $t->string('once', 100);
            $t->char('asked', 64);
            $t->unsignedSmallInteger('status')->nullable();
            $t->longText('answer')->nullable();
            $t->dateTime('created_at');
            $t->unique(['api_key_id', 'once']);
        });
        Schema::create('webhooks', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('url', 500);
            $t->json('events');
            $t->text('secret');
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('webhook_id')->constrained('webhooks')->cascadeOnDelete();
            $t->string('event', 40);
            $t->string('about', 120)->nullable();
            $t->longText('body');
            $t->string('status', 20)->default('waiting'); // waiting | sent | given_up
            $t->unsignedSmallInteger('tries')->default(0);
            $t->dateTime('next_at')->nullable();
            $t->unsignedSmallInteger('answer_code')->nullable();
            $t->string('answer', 300)->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'next_at']);
        });
        Schema::create('file_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('direction', 3); // out | in
            $t->string('what', 20);
            $t->string('place', 10); // sftp | folder
            $t->string('host', 200)->nullable();
            $t->unsignedInteger('port')->default(22);
            $t->string('username', 100)->nullable();
            $t->text('password')->nullable();
            $t->string('host_key', 100)->nullable();
            $t->string('path', 300);
            $t->string('every', 10)->default('day'); // hour | day
            $t->string('at', 5)->default('05:00');
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $t->boolean('is_active')->default(true);
            $t->dateTime('next_at')->nullable();
            $t->timestamps();
        });
        Schema::create('file_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('file_job_id')->constrained('file_jobs')->cascadeOnDelete();
            $t->string('status', 10); // ok | failed | nothing
            $t->string('words', 300);
            $t->string('file', 200)->nullable();
            $t->foreignId('data_import_id')->nullable()->constrained('data_imports')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['file_runs', 'file_jobs', 'webhook_deliveries', 'webhooks', 'api_answers', 'api_days', 'api_keys'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
