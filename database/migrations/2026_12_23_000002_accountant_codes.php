<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The number the accountant's own program has for an account (docs/modules/07-finance-accounts/7.12-for-the-accountant.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gl_accounts', fn (Blueprint $table) => $table->string('export_code', 20)->nullable());
    }

    public function down(): void
    {
        Schema::table('gl_accounts', fn (Blueprint $table) => $table->dropColumn('export_code'));
    }
};
