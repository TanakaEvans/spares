<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Several companies in one business (docs/modules/10-system-administration/10.14-companies.md). No company = the first one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', fn (Blueprint $t) => $t->string('short_code', 5)->nullable()->unique());
        Schema::table('gl_years', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->constrained('companies');
            $t->dropUnique(['name']);
            $t->unique(['company_id', 'name']);
        });
        Schema::table('vat_returns', fn (Blueprint $t) => $t->foreignId('company_id')->nullable()->constrained('companies'));
        Schema::table('bank_accounts', fn (Blueprint $t) => $t->foreignId('company_id')->nullable()->constrained('companies'));
        Schema::table('number_sequences', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->constrained('companies');
            $t->unique(['type', 'company_id']);
        });
        foreach (['customers', 'suppliers'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('sister_company_id')->nullable()->unique()->constrained('companies'));
        }
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->foreignId('sales_document_id')->nullable()->constrained('sales_documents');
            $t->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders');
        });
        Schema::table('stock_transfer_lines', fn (Blueprint $t) => $t->decimal('price', 15, 4)->nullable());
    }

    public function down(): void
    {
        Schema::table('stock_transfer_lines', fn (Blueprint $t) => $t->dropColumn('price'));
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('purchase_order_id');
            $t->dropConstrainedForeignId('sales_document_id');
        });
        foreach (['suppliers', 'customers'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['sister_company_id']);
                $t->dropUnique(['sister_company_id']);
                $t->dropColumn('sister_company_id');
            });
        }
        Schema::table('number_sequences', function (Blueprint $t) {
            $t->dropForeign(['company_id']);
            $t->dropUnique(['type', 'company_id']);
            $t->dropColumn('company_id');
        });
        Schema::table('bank_accounts', fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        Schema::table('vat_returns', fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        Schema::table('gl_years', function (Blueprint $t) {
            $t->dropForeign(['company_id']);
            $t->dropUnique(['company_id', 'name']);
            $t->dropColumn('company_id');
            $t->unique('name');
        });
        Schema::table('companies', function (Blueprint $t) {
            $t->dropUnique(['short_code']);
            $t->dropColumn('short_code');
        });
    }
};
