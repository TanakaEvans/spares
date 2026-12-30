<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central database: who our customers are and where their databases live. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_servers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('connection', 60)->default('central'); // admin connection in config/database.php
            $t->unsignedInteger('max_businesses')->default(500);
            $t->boolean('accepts_new')->default(true);
            $t->timestamps();
        });

        Schema::create('businesses', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->string('name', 150);
            $t->string('slug', 60)->unique();
            $t->string('status', 20)->default('creating')->index();
            $t->unsignedTinyInteger('wave')->default(3); // 0 ours, 1 volunteers, 2 first tenth, 3 everyone
            $t->foreignId('database_server_id')->nullable()->constrained('database_servers');
            $t->string('release', 30)->nullable();
            $t->text('signing_key')->nullable(); // encrypted
            $t->string('contact_name', 150)->nullable();
            $t->string('contact_email', 190)->nullable();
            $t->string('contact_phone', 40)->nullable();
            $t->json('data')->nullable(); // database name, user and encrypted password
            $t->timestamp('last_backup_at')->nullable();
            $t->string('last_health', 10)->nullable();
            $t->timestamps();
        });

        Schema::create('business_domains', function (Blueprint $t) {
            $t->id();
            $t->string('domain', 190)->unique();
            $t->string('tenant_id', 20); // the package's name for the business id
            $t->boolean('is_primary')->default(true);
            $t->timestamps();
            $t->foreign('tenant_id')->references('id')->on('businesses')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('platform_users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('email', 190)->unique();
            $t->string('password');
            $t->string('role', 20); // owner, billing, support, technical, partner
            $t->boolean('active')->default(true);
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
            $t->text('recovery_codes')->nullable();
            $t->unsignedInteger('failed_attempts')->default(0);
            $t->timestamp('locked_until')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        // Sessions of our own pages (a shop's sessions are in its own database).
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('platform_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $t->string('business_id', 20)->nullable()->index(); // kept after a business is deleted
            $t->string('event', 60)->index();
            $t->string('reason', 500)->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::create('releases', function (Blueprint $t) {
            $t->id();
            $t->string('version', 30);
            $t->string('business_id', 20)->nullable()->index();
            $t->string('result', 20); // updated, failed, stopped
            $t->text('message')->nullable();
            $t->timestamps();
        });

        Schema::create('usage_snapshots', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20);
            $t->date('taken_on');
            // Counts only. Never sales figures, names or prices (docs/product/10 §10.9).
            $t->unsignedInteger('branches')->default(0);
            $t->unsignedInteger('users')->default(0);
            $t->unsignedInteger('parts')->default(0);
            $t->unsignedInteger('documents_month')->default(0);
            $t->unsignedInteger('storage_mb')->default(0);
            $t->timestamp('last_activity_at')->nullable();
            $t->string('health', 10)->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'taken_on']);
        });

        Schema::create('backup_checks', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->index();
            $t->string('file', 190);
            $t->boolean('passed');
            $t->string('message', 500)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'backup_checks', 'usage_snapshots', 'releases', 'platform_audit_logs', 'platform_users', 'business_domains', 'businesses', 'database_servers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
