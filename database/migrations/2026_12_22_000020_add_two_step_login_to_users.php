<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->dateTime('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->text('recovery_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('auth_users', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_step', 'recovery_codes']));
    }
};
