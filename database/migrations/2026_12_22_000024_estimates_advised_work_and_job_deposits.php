<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Estimates, what the customer said, work we advised, and deposits on a job (docs/product/06-workshop-pro.md §6.5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_card_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->string('number', 40)->unique();
            $table->string('kind', 10)->default('first'); // first | extra
            $table->string('status', 15)->default('draft'); // draft | sent | approved | part_approved | declined
            $table->decimal('total_incl', 15, 2)->default(0); // as it was sent
            $table->decimal('approved_incl', 15, 2)->default(0); // what the customer said yes to
            $table->dateTime('sent_at')->nullable();
            $table->string('sent_via', 15)->nullable(); // print | whatsapp | shown
            $table->dateTime('decided_at')->nullable();
            $table->string('decided_via', 15)->nullable(); // in_person | phone | whatsapp
            $table->string('decided_by_name', 100)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
        });
        foreach (['job_card_labours', 'job_card_parts'] as $lines) {
            Schema::table($lines, function (Blueprint $table) {
                $table->foreignId('estimate_id')->nullable()->constrained('job_card_estimates')->nullOnDelete();
                $table->boolean('approved')->default(true); // false: on an estimate, or the customer said no
            });
        }
        Schema::table('job_cards', function (Blueprint $table) {
            $table->decimal('agreed_limit', 15, 2)->nullable(); // "do it, as long as it stays under this"
            $table->string('agreed_by', 100)->nullable();
        });
        Schema::create('vehicle_advised_work', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('customer_vehicles')->cascadeOnDelete();
            $table->foreignId('job_card_id')->nullable()->constrained('job_cards')->nullOnDelete(); // where it was seen
            $table->string('description', 255);
            $table->string('priority', 15)->default('next_service'); // safety | soon | next_service
            $table->decimal('amount_incl', 15, 2)->default(0); // what it would have cost that day
            $table->json('lines')->nullable(); // to put the same work on a later job
            $table->string('status', 10)->default('open'); // open | done | dropped
            $table->foreignId('done_job_id')->nullable()->constrained('job_cards')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'status']);
        });
        Schema::create('job_card_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches');
            $table->decimal('amount', 15, 2);
            $table->string('method', 15);
            $table->string('reference', 100)->nullable();
            $table->foreignId('pay_way_id')->nullable()->constrained('pay_ways')->nullOnDelete();
            $table->string('currency', 3)->nullable();
            $table->decimal('exchange_rate', 15, 6)->nullable();
            $table->decimal('amount_fc', 15, 2)->nullable();
            $table->string('state', 12)->default('held'); // held | used | given_back
            $table->date('given_back_on')->nullable();
            $table->foreignId('gl_journal_id')->nullable()->constrained('gl_journals')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
        });
        // A workshop that is already at work keeps its way of working until it chooses otherwise.
        if (DB::table('job_cards')->exists()) {
            DB::table('settings')->updateOrInsert(['key' => 'feature.workshop.estimates', 'branch_id' => null], ['value' => '0', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_card_deposits');
        Schema::dropIfExists('vehicle_advised_work');
        Schema::table('job_cards', fn (Blueprint $table) => $table->dropColumn(['agreed_limit', 'agreed_by']));
        foreach (['job_card_labours', 'job_card_parts'] as $lines) {
            Schema::table($lines, function (Blueprint $table) {
                $table->dropConstrainedForeignId('estimate_id');
                $table->dropColumn('approved');
            });
        }
        Schema::dropIfExists('job_card_estimates');
    }
};
