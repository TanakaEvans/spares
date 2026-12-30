<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Until today a special changed no price, so what was written down is switched
 * off: nobody may find that prices went down overnight. *Enable* starts one.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('promotions')->update(['is_active' => false]);
    }

    public function down(): void {}
};
