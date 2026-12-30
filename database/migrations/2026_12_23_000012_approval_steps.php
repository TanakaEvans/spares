<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who must say yes, in which order, and who stands in (10.15). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->string('rule', 40);
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->decimal('above', 15, 2)->default(0);
            $table->foreignId('role_id')->nullable()->constrained('auth_roles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->cascadeOnDelete();
            $table->timestamps();
            $table->index(['rule', 'branch_id']);
        });
        Schema::create('approval_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->unsignedTinyInteger('step')->default(0);
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->foreignId('for_user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->boolean('yes');
            $table->string('answer', 255)->nullable();
            $table->timestamps();
        });
        Schema::create('approval_stand_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $table->foreignId('stand_in_id')->constrained('auth_users')->cascadeOnDelete();
            $table->date('from_day');
            $table->date('to_day');
            $table->timestamps();
        });
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->string('kind', 10)->default('ask'); // ask | sign_in
            $table->json('steps')->nullable();
            $table->unsignedTinyInteger('step')->default(0);
            $table->dateTime('step_since')->nullable();
            $table->dateTime('reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('approval_requests', fn (Blueprint $table) => $table->dropColumn(['kind', 'steps', 'step', 'step_since', 'reminded_at']));
        Schema::dropIfExists('approval_stand_ins');
        Schema::dropIfExists('approval_answers');
        Schema::dropIfExists('approval_steps');
    }
};
