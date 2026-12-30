<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The old starting values were saved as if the shop had chosen them. No mail can leave from that address. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'comms.email_from_address')->where('value', 'no-reply@sparespro.local')->delete();
        DB::table('settings')->where('key', 'comms.email_from_name')->where('value', 'SparesPro')->delete();
        Cache::forget('settings.all');
    }

    public function down(): void
    {
        // Nothing to put back: without a choice the shop's own name is used.
    }
};
