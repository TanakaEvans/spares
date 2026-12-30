<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->table('businesses', function (Blueprint $table) {
            // One practice copy for each shop: the unique index decides between two people pressing at once.
            $table->string('practice_of', 40)->nullable()->unique();
            $table->dateTime('shut_until')->nullable(); // while its database is being changed or put back
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('businesses', function (Blueprint $table) {
            $table->dropUnique(['practice_of']);
            $table->dropColumn(['practice_of', 'shut_until']);
        });
    }
};
