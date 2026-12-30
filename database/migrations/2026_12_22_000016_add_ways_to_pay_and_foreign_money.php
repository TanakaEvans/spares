<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Two currencies and ways to pay (docs/product/14, Phase 21). The books stay in one currency; beside it the real notes are counted. */
return new class extends Migration
{
    private const MONEY = ['sales_payments', 'customer_receipts', 'supplier_payments'];

    public function up(): void
    {
        Schema::create('pay_ways', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 40);
            $t->string('method', 10); // cash | card | eft: where the older lists and reports count it
            $t->string('currency', 3);
            $t->foreignId('gl_account_id')->constrained('gl_accounts');
            $t->boolean('needs_reference')->default(false);
            $t->string('fiscal_type', 20)->nullable(); // what the tax office calls it
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(100);
            $t->timestamps();
        });
        Schema::table('gl_accounts', fn (Blueprint $t) => $t->string('currency', 3)->nullable()); // only where it is not the currency of the books
        Schema::table('gl_journal_lines', fn (Blueprint $t) => $t->decimal('amount_fc', 15, 2)->nullable()); // in the account's own currency, money out is negative
        Schema::table('sales_documents', function (Blueprint $t) {
            $t->string('currency', 3)->nullable();
            $t->decimal('exchange_rate', 15, 6)->default(1);
        });
        foreach (self::MONEY as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('pay_way_id')->nullable()->constrained('pay_ways')->nullOnDelete();
                $t->string('currency', 3)->nullable();
                $t->decimal('exchange_rate', 15, 6)->default(1);
                $t->decimal('amount_fc', 15, 2)->nullable();
            });
        }
        Schema::table('sales_payments', function (Blueprint $t) {
            $t->boolean('change_in_base')->default(false); // paid in ZiG, change in US dollars
            $t->decimal('rounding', 8, 2)->default(0);
        });
        Schema::table('cash_movements', function (Blueprint $t) {
            $t->string('currency', 3)->nullable();
            $t->decimal('amount_fc', 15, 2)->nullable();
        });
        if (DB::table('gl_accounts')->where('account_code', '6950')->exists()) { // a shop that has its books already
            DB::table('gl_accounts')->insertOrIgnore(['account_code' => '6960', 'name' => 'Exchange Gain/Loss', 'plain_name' => 'Exchange profit or loss', 'type' => 'expense', 'category' => 'operating',
                'is_control_account' => false, 'normal_balance' => 'debit', 'allow_direct_posting' => true, 'is_active' => true, 'show_in_expenses' => false, 'default_vat' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('cash_movements', fn (Blueprint $t) => $t->dropColumn(['currency', 'amount_fc']));
        Schema::table('sales_payments', fn (Blueprint $t) => $t->dropColumn(['change_in_base', 'rounding']));
        foreach (self::MONEY as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('pay_way_id');
                $t->dropColumn(['currency', 'exchange_rate', 'amount_fc']);
            });
        }
        Schema::table('sales_documents', fn (Blueprint $t) => $t->dropColumn(['currency', 'exchange_rate']));
        Schema::table('gl_journal_lines', fn (Blueprint $t) => $t->dropColumn('amount_fc'));
        Schema::table('gl_accounts', fn (Blueprint $t) => $t->dropColumn('currency'));
        Schema::dropIfExists('pay_ways');
    }
};
