<?php

use App\Services\PartWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The words and numbers by which a part is found (App\Services\PartWords), and cars by their VIN (App\Services\CarNumbers).
 * SparesPro V2.5 has a migration with this same name and the same two tables, so that this shop can move to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_terms', function (Blueprint $t) {
            $t->string('term', 40);
            $t->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $t->primary(['term', 'part_id']);
            $t->index(['part_id', 'term']);
        });
        Schema::create('part_words', function (Blueprint $t) {
            $t->unsignedBigInteger('part_id')->primary();
            $t->dateTime('made_at');
            $t->foreign('part_id')->references('id')->on('parts')->cascadeOnDelete();
        });
        Schema::table('customer_vehicles', fn (Blueprint $t) => $t->index('vin'));
        PartWords::catchUp(); // or nothing is found
    }

    public function down(): void
    {
        Schema::table('customer_vehicles', fn (Blueprint $t) => $t->dropIndex(['vin']));
        Schema::dropIfExists('part_words');
        Schema::dropIfExists('part_terms');
    }
};
