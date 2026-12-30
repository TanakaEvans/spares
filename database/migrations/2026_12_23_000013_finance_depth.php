<?php

use App\Models\GlAccount;
use App\Models\NumberSequence;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Departments in the books, budgets, things we own, entries that repeat and the end of the year (7.14). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', fn (Blueprint $t) => $t->string('work', 20)->nullable()); // counter | workshop
        Schema::table('gl_journal_lines', fn (Blueprint $t) => $t->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete());
        Schema::table('gl_years', function (Blueprint $t) {
            $t->decimal('result', 15, 2)->nullable();
            $t->json('figures')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->dateTime('closed_at')->nullable();
        });

        Schema::create('budgets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('name', 80);
            $t->date('starts_on');
            $t->boolean('in_use')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('budget_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('budget_id')->constrained('budgets')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('gl_accounts')->cascadeOnDelete();
            $t->date('month');
            $t->decimal('amount', 15, 2);
            $t->index(['budget_id', 'month']);
        });

        Schema::create('fixed_assets', function (Blueprint $t) {
            $t->id();
            $t->string('asset_number', 40)->unique();
            $t->string('name', 150);
            $t->string('serial', 80)->nullable();
            $t->foreignId('branch_id')->constrained('branches');
            $t->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $t->foreignId('account_id')->constrained('gl_accounts');
            $t->date('bought_on');
            $t->decimal('cost', 15, 2);
            $t->decimal('worth_at_end', 15, 2)->default(0);
            $t->decimal('written_off_before', 15, 2)->default(0);
            $t->unsignedSmallInteger('months');
            $t->date('first_month');
            $t->string('entered_as', 20); // bank | owner | had | books
            $t->foreignId('journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $t->date('gone_on')->nullable();
            $t->decimal('gone_for', 15, 2)->nullable();
            $t->string('gone_note')->nullable();
            $t->foreignId('gone_journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('asset_months', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixed_asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $t->date('month');
            $t->decimal('amount', 15, 2);
            $t->foreignId('journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $t->timestamps();
            $t->unique(['fixed_asset_id', 'month']);
        });

        Schema::create('standing_entries', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20); // same | ahead | to_come
            $t->string('name', 150);
            $t->foreignId('branch_id')->constrained('branches');
            $t->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $t->foreignId('account_id')->nullable()->constrained('gl_accounts');
            $t->decimal('amount', 15, 2);
            $t->json('lines')->nullable();
            $t->date('first_month');
            $t->unsignedSmallInteger('months')->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('standing_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('standing_entry_id')->constrained('standing_entries')->cascadeOnDelete();
            $t->date('month');
            $t->foreignId('journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $t->timestamps();
            $t->unique(['standing_entry_id', 'month']);
        });

        if (GlAccount::where('account_code', '6950')->exists()) { // a new business gets it from the seeder
            NumberSequence::firstOrCreate(['type' => 'asset', 'branch_id' => null], ['prefix' => 'AST', 'include_date' => false, 'date_format' => 'Ymd', 'padding' => 4, 'reset_frequency' => 'never']);
            GlAccount::firstOrCreate(['account_code' => '6970'], ['name' => 'Loss on Things Sold', 'type' => 'expense', 'category' => 'operating', 'is_control_account' => false, 'normal_balance' => 'debit', 'allow_direct_posting' => true, 'is_active' => true, 'plain_name' => 'Loss on things sold']);
        }
    }

    public function down(): void
    {
        foreach (['standing_runs', 'standing_entries', 'asset_months', 'fixed_assets', 'budget_lines', 'budgets'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('gl_years', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closed_by');
            $t->dropColumn(['result', 'figures', 'closed_at']);
        });
        Schema::table('gl_journal_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        Schema::table('departments', fn (Blueprint $t) => $t->dropColumn('work'));
    }
};
