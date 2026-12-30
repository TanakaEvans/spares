<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The car when it came, and before it leaves (docs/product/06-workshop-pro.md §6.4 and §6.9). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_card_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->unique()->constrained('job_cards')->cascadeOnDelete();
            $table->json('in_answers')->nullable(); // [{item, answer: yes|no}]
            $table->unsignedTinyInteger('fuel')->nullable(); // quarters of a tank: 0 to 4
            $table->json('marks')->nullable(); // [{x, y, kind}] in percent of the outline
            $table->string('remarks', 1000)->nullable();
            $table->string('signature_path')->nullable();
            $table->string('signed_by', 100)->nullable();
            $table->foreignId('in_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('in_at')->nullable();
            $table->json('out_answers')->nullable(); // [{item, answer: ok|not_here}]
            $table->foreignId('out_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('out_at')->nullable();
            $table->string('collected_by', 100)->nullable();
            $table->string('returned', 500)->nullable(); // old parts, keys, tools
            $table->dateTime('collected_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_card_checks');
    }
};
