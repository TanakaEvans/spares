<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A change of a country value from a date, asked by one of us and agreed by another. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('country_values', function (Blueprint $t) {
            $t->id();
            $t->char('country', 2);
            $t->string('key', 100);
            $t->string('value', 255);
            $t->date('starts_on');
            $t->string('source', 255);
            $t->string('reason', 500);
            $t->string('status', 10)->default('waiting'); // waiting, agreed, refused, taken_back
            $t->foreignId('asked_by')->constrained('platform_users');
            $t->foreignId('decided_by')->nullable()->constrained('platform_users');
            $t->timestamps();
            $t->index(['status', 'country', 'key']);
        });
        Schema::table('signups', fn (Blueprint $t) => $t->char('country', 2)->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('country_values');
        Schema::table('signups', fn (Blueprint $t) => $t->dropColumn('country'));
    }
};
