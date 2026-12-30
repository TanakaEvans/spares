<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Approvals that wait for the owner, and what a login page needs for staff without email. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('rule', 40);
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('label', 200);
            $table->decimal('amount', 15, 2)->nullable();
            $table->nullableMorphs('subject');
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('waiting'); // waiting | approved | declined
            $table->foreignId('requested_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('answer', 255)->nullable();
            $table->timestamps();
            $table->index(['status', 'branch_id']);
        });

        Schema::table('auth_users', function (Blueprint $table) {
            $table->string('email', 150)->nullable()->change();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('signed_out_at')->nullable(); // every sign-in before this moment is over
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
        Schema::table('auth_users', fn (Blueprint $table) => $table->dropColumn(['last_login_at', 'signed_out_at']));
    }
};
