<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 18.9: own server, own update time, own test copy and agreed service. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $t) {
            $t->boolean('is_copy')->default(false); // with practice_of: a test copy with the shop's own data
            $t->dateTime('copied_at')->nullable();
            $t->unsignedTinyInteger('update_day')->nullable(); // 1 Monday to 7 Sunday; empty: any day
            $t->unsignedTinyInteger('update_hour')->nullable(); // empty: with its wave
            $t->decimal('service_percent', 5, 2)->nullable(); // empty: nothing agreed
            $t->unsignedSmallInteger('service_answer_hours')->nullable();
            $t->date('service_since')->nullable();
            $t->json('moved_from')->nullable(); // the old database, until it is removed
        });
        Schema::create('service_days', function (Blueprint $t) {
            $t->id();
            $t->string('business_id', 20);
            $t->date('day');
            $t->unsignedSmallInteger('watched')->default(0); // minutes
            $t->unsignedSmallInteger('down')->default(0);
            $t->unsignedSmallInteger('planned')->default(0);
            $t->unsignedInteger('total_ms')->default(0);
            $t->json('faults')->nullable(); // [["14:05","no answer"], ...]
            $t->timestamps();
            $t->unique(['business_id', 'day']);
        });
        Schema::table('help_requests', fn (Blueprint $t) => $t->dateTime('answered_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('help_requests', fn (Blueprint $t) => $t->dropColumn('answered_at'));
        Schema::dropIfExists('service_days');
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn(['is_copy', 'copied_at', 'update_day', 'update_hour', 'service_percent', 'service_answer_hours', 'service_since', 'moved_from']));
    }
};
