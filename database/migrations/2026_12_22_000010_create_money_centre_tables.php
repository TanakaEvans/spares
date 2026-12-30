<?php

use App\Models\NumberSequence;
use App\Models\SupplierInvoice;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Money centre (docs/product/04-money-centre.md): expenses, bills, promises to pay, cash movements. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->string('plain_name', 80)->nullable();
            $table->string('icon', 30)->nullable();
            $table->boolean('show_in_expenses')->default(false);
            $table->boolean('default_vat')->default(false);
        });

        Schema::create('repeating_bills', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('gl_account_id')->constrained('gl_accounts');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('payee', 150)->nullable();
            $table->decimal('usual_amount', 15, 2);
            $table->unsignedTinyInteger('day_of_month');
            $table->date('next_due');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'next_due']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number', 30)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('expense_date');
            $table->date('due_date')->nullable();
            $table->foreignId('gl_account_id')->constrained('gl_accounts'); // the kind of expense
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->string('payee', 150)->nullable();
            $table->decimal('amount_excl', 15, 2);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->string('paid_from', 10); // till | petty | bank | owner | later
            $table->foreignId('paid_account_id')->nullable()->constrained('gl_accounts'); // null = not paid yet
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->string('slip_path', 255)->nullable();
            $table->string('status', 12); // paid | unpaid | settled | cancelled
            $table->foreignId('gl_journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $table->foreignId('repeating_bill_id')->nullable()->constrained('repeating_bills')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['branch_id', 'expense_date']);
            $table->index(['supplier_id', 'status']);
        });

        Schema::create('payment_promises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('promised_for');
            $table->string('status', 12)->default('open'); // open | kept | part_kept | broken | replaced
            $table->unsignedBigInteger('after_receipt_id')->default(0); // money received later than this counts
            $table->foreignId('taken_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['status', 'promised_for']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // CashMovementService::TYPES
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('from_account_id')->nullable()->constrained('gl_accounts');
            $table->foreignId('to_account_id')->nullable()->constrained('gl_accounts');
            $table->decimal('amount', 15, 2);
            $table->decimal('expected', 15, 2)->nullable(); // counts only
            $table->decimal('counted', 15, 2)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('gl_journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'type']);
        });

        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->foreignId('supplier_invoice_id')->nullable()->change();
            $table->string('payable_type', 120)->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->index(['payable_type', 'payable_id']);
        });
        DB::table('payment_allocations')->update(['payable_type' => SupplierInvoice::class, 'payable_id' => DB::raw('supplier_invoice_id')]);

        // A business that is already working gets the new accounts and number series now; a new one gets them from its seeders.
        if (DB::table('gl_accounts')->exists()) {
            (new ChartOfAccountsSeeder)->moneyCentre();
        }
        if (DB::table('number_sequences')->exists()) {
            NumberSequence::firstOrCreate(['type' => 'expense', 'branch_id' => null],
                ['prefix' => 'EXP', 'include_date' => true, 'date_format' => 'Ymd', 'padding' => 4, 'reset_frequency' => 'never']);
        }
    }

    public function down(): void
    {
        DB::table('payment_allocations')->whereNull('supplier_invoice_id')->delete();
        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->dropIndex(['payable_type', 'payable_id']);
            $table->dropColumn(['payable_type', 'payable_id']);
            $table->foreignId('supplier_invoice_id')->nullable(false)->change();
        });
        foreach (['cash_movements', 'payment_promises', 'expenses', 'repeating_bills'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('gl_accounts', fn (Blueprint $table) => $table->dropColumn(['plain_name', 'icon', 'show_in_expenses', 'default_vat']));
    }
};
