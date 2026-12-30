<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Work done by somebody else, and an account that pays for a car it does not bring (docs/product/06-workshop-pro.md §6.7, §6.9). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_card_labours', function (Blueprint $table) {
            $table->string('outside_by', 150)->nullable(); // filled: another business does this
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete(); // their bill
        });
        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('bill_to_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('order_number', 60)->nullable(); // of the one who pays
        });
        Schema::table('customers', fn (Blueprint $table) => $table->boolean('needs_order_number')->default(false));
        Schema::table('sales_documents', fn (Blueprint $table) => $table->string('order_number', 60)->nullable());
        if (DB::table('gl_accounts')->where('account_code', '5200')->exists()) { // a shop that has its books already
            DB::table('gl_accounts')->insertOrIgnore(['account_code' => '5250', 'name' => 'Outside Work', 'plain_name' => 'Outside work for jobs', 'type' => 'expense', 'category' => 'cogs',
                'is_control_account' => false, 'normal_balance' => 'debit', 'allow_direct_posting' => true, 'is_active' => true, 'show_in_expenses' => false, 'default_vat' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('sales_documents', fn (Blueprint $table) => $table->dropColumn('order_number'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('needs_order_number'));
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bill_to_customer_id');
            $table->dropColumn('order_number');
        });
        Schema::table('job_card_labours', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
            $table->dropColumn('outside_by');
        });
    }
};
