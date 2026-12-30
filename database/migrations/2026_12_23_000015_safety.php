<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where people are signed in, work accounts, and the chain over the audit log (10.17). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sign_ins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $t->string('ip', 45)->nullable();
            $t->string('device', 60)->nullable();
            $t->boolean('work_account')->default(false);
            $t->dateTime('seen_at');
            $t->dateTime('ended_at')->nullable();
            $t->string('ended_why', 20)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'ended_at']);
        });
        Schema::create('work_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40);
            $t->string('issuer', 300);
            $t->string('client_id', 300);
            $t->text('client_secret');
            $t->boolean('only')->default(false);
            $t->timestamps();
        });
        Schema::table('auth_users', fn (Blueprint $t) => $t->string('work_account_id', 255)->nullable()->index());
        Schema::create('audit_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('audit_log_id')->unique();
            $t->char('content', 64);
            $t->char('hash', 64);
            $t->char('seal', 64)->nullable();
            $t->char('seal_key', 8)->nullable();
            $t->dateTime('made_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_links');
        Schema::table('auth_users', fn (Blueprint $t) => $t->dropColumn('work_account_id'));
        Schema::dropIfExists('work_accounts');
        Schema::dropIfExists('sign_ins');
    }
};
