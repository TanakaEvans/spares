<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A lay-by keeps goods aside, its money is in the books and it ends with an invoice (docs/modules/02-sales-pos/2.8). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laybys', function (Blueprint $t) {
            $t->foreignId('document_id')->nullable()->after('branch_id')->constrained('sales_documents'); // the goods, at the agreed prices
            $t->foreignId('invoice_id')->nullable()->after('document_id')->constrained('sales_documents');
            $t->boolean('in_books')->default(false)->after('deposit_paid'); // false: made before this, its money was never booked
            $t->decimal('kept_amount', 15, 2)->default(0)->after('in_books');
            $t->date('ended_on')->nullable()->after('status');
        });
        Schema::table('layby_payments', function (Blueprint $t) {
            $t->string('reference', 100)->nullable()->after('method');
            $t->foreignId('pay_way_id')->nullable()->after('reference')->constrained('pay_ways');
            $t->string('currency', 3)->nullable()->after('pay_way_id');
            $t->decimal('exchange_rate', 15, 6)->default(1)->after('currency');
            $t->decimal('amount_fc', 15, 2)->nullable()->after('exchange_rate');
            $t->decimal('rounding', 8, 2)->default(0)->after('amount_fc');
            $t->foreignId('gl_journal_id')->nullable()->after('rounding')->constrained('gl_journals');
            $t->foreignId('received_by')->nullable()->after('gl_journal_id')->constrained('auth_users')->nullOnDelete();
            $t->decimal('given_back', 15, 2)->default(0)->after('received_by');
            $t->date('given_back_on')->nullable()->after('given_back');
        });
    }

    public function down(): void
    {
        Schema::table('layby_payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pay_way_id');
            $t->dropConstrainedForeignId('gl_journal_id');
            $t->dropConstrainedForeignId('received_by');
            $t->dropColumn(['reference', 'currency', 'exchange_rate', 'amount_fc', 'rounding', 'given_back', 'given_back_on']);
        });
        Schema::table('laybys', function (Blueprint $t) {
            $t->dropConstrainedForeignId('document_id');
            $t->dropConstrainedForeignId('invoice_id');
            $t->dropColumn(['in_books', 'kept_amount', 'ended_on']);
        });
    }
};
