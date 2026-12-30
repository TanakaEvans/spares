<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Statements from the bank beside the books (docs/modules/07-finance-accounts/7.5-cash-bank-management.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->json('csv_map')->nullable(); // which column is what in the files of this bank
            $table->date('starts_on')->nullable(); // the first line we have
            $table->decimal('opening_balance', 15, 2)->nullable(); // what the bank said just before it
            $table->decimal('statement_balance', 15, 2)->nullable();
            $table->date('statement_on')->nullable();
            $table->date('reconciled_to')->nullable();
        });
        Schema::create('bank_loads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnDelete();
            $table->string('file_name', 200);
            $table->char('file_hash', 64);
            $table->unsignedInteger('lines')->default(0);
            $table->unsignedInteger('known')->default(0); // were there already
            $table->unsignedInteger('left_out')->default(0); // no date or amount
            $table->json('before')->nullable(); // balances as they were, to take a load back
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bank_account_id', 'file_hash']);
        });
        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->foreignId('load_id')->nullable()->constrained('bank_loads')->cascadeOnDelete();
            $table->char('fingerprint', 40)->nullable();
            $table->string('done_how', 10)->nullable(); // auto | hand | written
            $table->foreignId('done_by')->nullable()->constrained('auth_users')->nullOnDelete();

            $table->unique(['bank_account_id', 'fingerprint']);
            $table->index(['bank_account_id', 'reconciled', 'txn_date']);
        });
        Schema::create('bank_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_line_id')->constrained('bank_statement_lines')->cascadeOnDelete();
            $table->foreignId('gl_journal_line_id')->unique()->constrained('gl_journal_lines')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_matches');
        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->dropForeign(['bank_account_id']);
            $table->dropIndex(['bank_account_id', 'reconciled', 'txn_date']);
            $table->dropUnique(['bank_account_id', 'fingerprint']);
            $table->foreign('bank_account_id')->references('id')->on('bank_accounts')->cascadeOnDelete();
            $table->dropConstrainedForeignId('load_id');
            $table->dropConstrainedForeignId('done_by');
            $table->dropColumn(['fingerprint', 'done_how']);
        });
        Schema::dropIfExists('bank_loads');
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->dropColumn(['csv_map', 'starts_on', 'opening_balance', 'statement_balance', 'statement_on', 'reconciled_to']));
    }
};
