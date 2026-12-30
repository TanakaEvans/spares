<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One line, written every minute where there is a reading copy: its age there says how far the copy is behind. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('read_copy_beats', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->dateTime('at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('read_copy_beats');
    }
};
