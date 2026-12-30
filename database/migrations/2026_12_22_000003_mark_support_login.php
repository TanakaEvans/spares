<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            // Someone from SparesPro, let in by the owner. Not a person of the business: never counted or listed.
            $table->boolean('is_support')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('auth_users', fn (Blueprint $table) => $table->dropColumn('is_support'));
    }
};
