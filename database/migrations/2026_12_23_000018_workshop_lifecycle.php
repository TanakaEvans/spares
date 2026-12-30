<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Workshop from booking to handover (docs/product/17-inner-menus.md §17.4). Only new tables and empty columns. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_bays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('name', 60);
            $table->string('kind', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['branch_id', 'name']);
        });

        Schema::create('inspection_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->json('items');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('workshop_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->string('name', 120)->unique();
            $table->string('description', 500)->nullable();
            $table->foreignId('labour_code_id')->nullable()->constrained('labour_codes')->nullOnDelete();
            $table->foreignId('kit_id')->nullable()->constrained('kits')->nullOnDelete();
            $table->foreignId('inspection_template_id')->nullable()->constrained('inspection_templates')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('job_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('inspection_template_id')->nullable()->constrained('inspection_templates')->nullOnDelete();
            $table->string('name', 100);
            $table->foreignId('technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->json('answers');
            $table->string('summary', 1000)->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('job_inspection_id')->nullable()->constrained('job_inspections')->nullOnDelete();
            $table->string('item', 200)->nullable();
            $table->string('description', 255);
            $table->string('urgency', 20)->default('soon');
            $table->string('state', 20)->default('open'); // open, proposed, later, dismissed
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['state', 'job_card_id']);
        });

        Schema::create('job_card_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->string('what', 30);
            $table->string('text', 255);
            $table->dateTime('created_at')->index();
        });

        Schema::table('job_cards', fn (Blueprint $table) => $table->foreignId('bay_id')->nullable()->constrained('workshop_bays')->nullOnDelete());
        Schema::table('job_card_estimates', fn (Blueprint $table) => $table->unsignedSmallInteger('revision')->default(1));
        Schema::table('job_card_labours', fn (Blueprint $table) => $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete());
        Schema::table('suppliers', fn (Blueprint $table) => $table->boolean('does_outside_work')->default(false));
    }

    public function down(): void
    {
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('does_outside_work'));
        Schema::table('job_card_labours', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        Schema::table('job_card_estimates', fn (Blueprint $table) => $table->dropColumn('revision'));
        Schema::table('job_cards', fn (Blueprint $table) => $table->dropConstrainedForeignId('bay_id'));
        foreach (['job_card_events', 'job_findings', 'job_inspections', 'workshop_services', 'service_categories', 'inspection_templates', 'workshop_bays'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
