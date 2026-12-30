<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/modules/10-system-administration/10.10-alerts.md */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('once', 120)->unique();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('message', 500);
            $table->decimal('amount', 15, 2)->nullable();
            $table->unsignedInteger('times')->default(1);
            $table->string('route', 80)->nullable();
            $table->unsignedBigInteger('route_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('seen_at')->nullable();
            $table->foreignId('seen_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['seen_at', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
