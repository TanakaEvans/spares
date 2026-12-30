<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Follow-ups (docs/product/06-workshop-pro.md §6.11): the lists are worked out live; only what was said is kept. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // service | advised | how | licence
            $table->foreignId('vehicle_id')->constrained('customer_vehicles')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('job_card_id')->nullable()->constrained('job_cards')->cascadeOnDelete(); // how: the job we ask about
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('channel', 10)->nullable(); // whatsapp | phone; empty: nobody was asked
            $table->string('answer', 10)->default('asked'); // asked | not_now | happy | problem
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'kind', 'created_at']);
            $table->index(['kind', 'created_at']);
        });
        Schema::table('customers', fn (Blueprint $table) => $table->boolean('no_follow_ups')->default(false)); // "do not ask me again"
        Schema::table('customer_vehicles', fn (Blueprint $table) => $table->date('service_due_on')->nullable()->index()); // worked out at night from date and kilometres
    }

    public function down(): void
    {
        Schema::table('customer_vehicles', fn (Blueprint $table) => $table->dropColumn('service_due_on'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('no_follow_ups'));
        Schema::dropIfExists('workshop_follow_ups');
    }
};
