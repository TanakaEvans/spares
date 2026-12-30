<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MariaDB gives the first required "timestamp" of a table ON UPDATE
 * CURRENT_TIMESTAMP: clocking off would overwrite the time of clocking on.
 * A "datetime" keeps what was written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technician_time_logs', fn (Blueprint $t) => $t->dateTime('clock_on')->change());
        Schema::table('health_check_runs', fn (Blueprint $t) => $t->dateTime('ran_at')->change());
    }

    public function down(): void
    {
        // The old column type was the fault; there is nothing to go back to.
    }
};
