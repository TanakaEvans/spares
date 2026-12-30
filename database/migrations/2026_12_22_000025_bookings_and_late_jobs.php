<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A booking is a job card that waits for its car (docs/product/06-workshop-pro.md §6.3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dateTime('drop_off_at')->nullable()->index(); // booked for
            $table->decimal('estimated_hours', 10, 2)->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('late_told_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropIndex(['drop_off_at']);
            $table->dropColumn(['drop_off_at', 'estimated_hours', 'arrived_at', 'reminded_at', 'late_told_at']);
        });
    }
};
