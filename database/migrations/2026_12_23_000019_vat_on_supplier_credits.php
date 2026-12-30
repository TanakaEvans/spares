<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How much of a supplier's credit is VAT: that part is no longer claimed back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_returns', fn (Blueprint $t) => $t->decimal('credit_vat', 15, 2)->default(0)->after('credit_total'));
    }

    public function down(): void
    {
        Schema::table('supplier_returns', fn (Blueprint $t) => $t->dropColumn('credit_vat'));
    }
};
