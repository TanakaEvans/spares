<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** My jobs and clocking (docs/product/06-workshop-pro.md §6.6), and what a mechanic finds on a car. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('technicians', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete(); // signs in by themselves: no PIN
            $table->string('pin')->nullable(); // hashed
            $table->unsignedTinyInteger('pin_tries')->default(0);
            $table->dateTime('pin_locked_until')->nullable();
        });
        Schema::table('technician_time_logs', function (Blueprint $table) {
            $table->dateTime('clock_on')->change(); // MariaDB changes the first timestamp of a table by itself
            $table->string('stopped_for', 20)->nullable();
            $table->boolean('guessed')->default(false); // nobody pressed stop
        });
        Schema::create('technician_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->boolean('guessed')->default(false);
            $table->timestamps();
            $table->index(['technician_id', 'started_at']);
        });
        Schema::create('job_card_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->string('stage', 20)->default('work'); // checkin | work | done
            $table->boolean('is_finding')->default(false); // the office must do something with it
            $table->string('text', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_card_notes');
        Schema::dropIfExists('technician_days');
        Schema::table('technician_time_logs', fn (Blueprint $table) => $table->dropColumn(['stopped_for', 'guessed']));
        Schema::table('technicians', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['pin', 'pin_tries', 'pin_locked_until']);
        });
    }
};
