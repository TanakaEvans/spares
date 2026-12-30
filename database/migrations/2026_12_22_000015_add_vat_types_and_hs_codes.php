<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** VAT type and HS code: on the part type, and on a part only where it differs (docs/product/14, Phase 20). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['part_categories', 'parts'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('vat_type', 10)->nullable();
                $t->string('hs_code', 8)->nullable();
            });
        }
        Schema::table('sales_document_lines', fn (Blueprint $t) => $t->string('vat_type', 10)->default('standard'));
    }

    public function down(): void
    {
        foreach (['part_categories', 'parts'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['vat_type', 'hs_code']));
        }
        Schema::table('sales_document_lines', fn (Blueprint $t) => $t->dropColumn('vat_type'));
    }
};
