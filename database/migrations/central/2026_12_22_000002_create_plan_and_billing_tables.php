<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central database: plans, subscriptions, our invoices, sign-up, help and partners. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->longText('value')->nullable();
            $t->timestamps();
        });
        Schema::create('platform_counters', function (Blueprint $t) {
            $t->string('name', 40)->primary();
            $t->unsignedBigInteger('next')->default(1);
        });
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('code', 30)->unique();
            $t->string('email', 190)->nullable();
            $t->decimal('commission_pct', 5, 2)->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('platform_users', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->constrained('partners');
            $t->string('invite_hash', 64)->nullable()->unique();
            $t->dateTime('invite_expires_at')->nullable();
        });

        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('name', 80);
            $t->string('description', 255)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('public')->default(true); // on the price page and in My plan
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        // A published version never changes: customers stay on theirs until moved.
        Schema::create('plan_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained('plans');
            $t->unsignedInteger('version');
            $t->decimal('price_month', 15, 2);
            $t->decimal('price_year', 15, 2);
            $t->unsignedInteger('included_branches')->default(1);
            $t->unsignedInteger('included_users')->default(3);
            $t->decimal('price_branch', 15, 2)->default(0); // each extra one, a month
            $t->decimal('price_user', 15, 2)->default(0);
            $t->json('features'); // switch key => on | addon | no
            $t->json('limits');   // branches, users, storage_mb, documents_month => number or null
            $t->json('rules')->nullable(); // exceptions to the general rules
            $t->unsignedInteger('trial_days')->nullable(); // null: the general rule
            $t->timestamps();
            $t->unique(['plan_id', 'version']);
        });
        Schema::create('addons', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('name', 80);
            $t->string('description', 255)->nullable();
            $t->decimal('price_month', 15, 2);
            $t->json('features'); // list of switch keys
            $t->json('limits')->nullable(); // extra on top of the plan
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('discount_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->decimal('percent', 5, 2);
            $t->unsignedInteger('months');
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('used')->default(0);
            $t->date('expires_on')->nullable();
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->unique();
            $t->foreignId('plan_version_id')->constrained('plan_versions');
            $t->foreignId('next_plan_version_id')->nullable()->constrained('plan_versions');
            $t->string('period', 10)->default('month'); // month, year
            $t->string('next_period', 10)->nullable();
            $t->string('status', 20)->default('trial')->index(); // last worked-out status, for lists
            $t->date('trial_ends_on')->nullable();
            $t->unsignedTinyInteger('anchor_day')->nullable();
            $t->date('period_starts_on')->nullable();
            $t->date('period_ends_on')->nullable(); // last day included
            $t->dateTime('paused_at')->nullable(); // by us
            $t->string('pause_reason', 500)->nullable();
            $t->date('cancel_on')->nullable(); // last day
            $t->date('closed_on')->nullable();
            $t->string('cancel_reason', 500)->nullable();
            $t->decimal('discount_pct', 5, 2)->default(0);
            $t->date('discount_until')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained('partners');
            $t->decimal('credit', 15, 2)->default(0); // paid too much, or credited
            $t->timestamps();
        });
        Schema::create('subscription_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $t->foreignId('addon_id')->constrained('addons');
            $t->decimal('price_month', 15, 2);
            $t->date('free_until')->nullable();
            $t->date('ends_on')->nullable(); // last day
            $t->timestamps();
        });
        Schema::create('business_exceptions', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->index();
            $t->string('kind', 10); // feature, limit, rule
            $t->string('key', 60);
            $t->string('value', 100)->nullable();
            $t->date('until')->nullable();
            $t->string('reason', 500);
            $t->timestamps();
            $t->unique(['business_id', 'kind', 'key']);
        });

        Schema::create('platform_invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->string('business_id', 20)->index();
            $t->string('kind', 10)->default('invoice'); // invoice, credit
            $t->foreignId('credits_id')->nullable()->constrained('platform_invoices');
            $t->string('cycle_key', 60)->nullable()->unique(); // one invoice for one period, whatever happens
            $t->string('status', 10)->default('open')->index(); // open, paid, credited
            $t->date('issued_on');
            $t->date('due_on');
            $t->date('period_from')->nullable();
            $t->date('period_to')->nullable();
            $t->json('seller'); // as they were on the day
            $t->json('buyer');
            $t->json('lines');
            $t->decimal('subtotal', 15, 2);
            $t->decimal('vat_rate', 5, 2)->default(0);
            $t->decimal('vat', 15, 2)->default(0);
            $t->decimal('total', 15, 2);
            $t->decimal('paid', 15, 2)->default(0);
            $t->json('sent')->nullable(); // which mails and card attempts were made
            $t->string('reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('platform_bank_lines', function (Blueprint $t) {
            $t->id();
            $t->date('on_date');
            $t->string('description', 255);
            $t->decimal('amount', 15, 2);
            $t->string('fingerprint', 64)->unique(); // the same statement may be loaded twice
            $t->string('suggested_business_id', 20)->nullable();
            $t->string('status', 10)->default('new')->index(); // new, used, ignored
            $t->timestamps();
        });
        Schema::create('platform_payments', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->index();
            $t->string('method', 10); // transfer, card, other
            $t->decimal('amount', 15, 2);
            $t->date('received_on');
            $t->string('reference', 150)->nullable();
            $t->string('provider_ref', 100)->nullable()->unique();
            $t->foreignId('bank_line_id')->nullable()->unique()->constrained('platform_bank_lines');
            $t->json('used_for')->nullable(); // invoice id => amount
            $t->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->unique();
            $t->string('provider', 30);
            $t->text('token'); // encrypted; the provider holds the card
            $t->string('label', 60);
            $t->timestamps();
        });
        Schema::create('payment_events', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 30);
            $t->string('event_id', 100);
            $t->string('type', 40);
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
        });

        Schema::create('signups', function (Blueprint $t) {
            $t->id();
            $t->string('business_name', 150);
            $t->string('slug', 60);
            $t->string('owner_name', 150);
            $t->string('email', 190)->index();
            $t->string('phone', 40)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('type', 10)->default('both');
            $t->foreignId('plan_id')->constrained('plans');
            $t->foreignId('partner_id')->nullable()->constrained('partners');
            $t->string('token_hash', 64)->unique();
            $t->dateTime('expires_at');
            $t->dateTime('finished_at')->nullable();
            $t->string('business_id', 20)->nullable();
            $t->string('terms_version', 40);
            $t->dateTime('terms_accepted_at');
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });
        Schema::create('help_requests', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->index();
            $t->string('person', 150);
            $t->string('contact', 190)->nullable();
            $t->text('message');
            $t->string('screen', 100)->nullable();
            $t->string('release', 30)->nullable();
            $t->string('health', 10)->nullable();
            $t->string('status', 10)->default('open')->index(); // open, answered, closed
            $t->text('answer')->nullable();
            $t->foreignId('answered_by')->nullable()->constrained('platform_users');
            $t->timestamps();
        });
        Schema::create('support_visits', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->index();
            $t->string('status', 10)->default('asked'); // asked, allowed, refused, ended
            $t->foreignId('platform_user_id')->nullable()->constrained('platform_users'); // null: anyone of us
            $t->string('reason', 500)->nullable();
            $t->unsignedInteger('hours')->nullable();
            $t->string('decided_by', 150)->nullable();
            $t->dateTime('expires_at')->nullable();
            $t->string('entry_hash', 64)->nullable()->unique(); // one-time way in
            $t->dateTime('entry_expires_at')->nullable();
            $t->foreignId('entered_by')->nullable()->constrained('platform_users');
            $t->dateTime('entered_at')->nullable();
            $t->timestamps();
        });
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->string('title', 150);
            $t->text('body');
            $t->string('audience', 10)->default('all'); // all, plan, release, place
            $t->string('audience_value', 80)->nullable();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->timestamps();
        });
        // Dangerous work: one asks, another of us agrees, then it happens.
        Schema::create('platform_approvals', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20); // restore, erase
            $t->string('business_id', 20)->index();
            $t->json('details')->nullable();
            $t->string('reason', 500);
            $t->foreignId('asked_by')->constrained('platform_users');
            $t->foreignId('decided_by')->nullable()->constrained('platform_users');
            $t->string('status', 10)->default('waiting'); // waiting, done, refused, failed
            $t->text('result')->nullable();
            $t->timestamps();
        });
        Schema::create('business_notes', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20)->index();
            $t->foreignId('platform_user_id')->nullable()->constrained('platform_users');
            $t->text('note');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['business_notes', 'platform_approvals', 'announcements', 'support_visits', 'help_requests', 'signups', 'payment_events', 'payment_methods',
            'platform_payments', 'platform_bank_lines', 'platform_invoices', 'business_exceptions', 'subscription_items', 'subscriptions',
            'discount_codes', 'addons', 'plan_versions', 'plans', 'platform_counters', 'platform_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('platform_users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('partner_id');
            $t->dropColumn(['invite_hash', 'invite_expires_at']);
        });
        Schema::dropIfExists('partners');
    }
};
