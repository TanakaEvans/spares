<?php

use App\Services\PartWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Parts are found by brand, car, engine code and chassis code too, and cars by their VIN (App\Services\CarNumbers). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_vehicles', fn (Blueprint $t) => $t->index('vin'));
        // Every part is read again. Its old words stay until then, so search goes on working meanwhile.
        DB::table('part_words')->delete();
        PartWords::catchUp();
    }

    public function down(): void
    {
        Schema::table('customer_vehicles', fn (Blueprint $t) => $t->dropIndex(['vin']));
    }
};
