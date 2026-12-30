<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where each person works. Everybody who can sign in today starts at the main branch. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->boolean('is_home')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'branch_id']);
        });

        $main = DB::table('branches')->orderByDesc('is_main_branch')->orderBy('id')->value('id');
        if (! $main) {
            return;
        }
        $branchByEmail = DB::table('employees')->whereNotNull('branch_id')->whereNotNull('email')->pluck('branch_id', 'email');
        foreach (DB::table('auth_users')->get(['id', 'email']) as $user) {
            DB::table('branch_user')->insert(['user_id' => $user->id, 'branch_id' => $branchByEmail[$user->email] ?? $main, 'is_home' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
    }
};
