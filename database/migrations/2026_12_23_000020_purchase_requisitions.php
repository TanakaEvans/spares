<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Somebody asks for parts to be bought (docs/product/18-purchase-requisitions.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requisitions', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('requested_by')->constrained('auth_users');
            $t->date('needed_by')->nullable();
            $t->boolean('urgent')->default(false);
            $t->string('purpose', 300)->nullable();
            // Only what a person decided. Ordered and done are worked out from the supplier orders.
            $t->string('status', 20)->default('draft');
            $t->decimal('estimated_total', 15, 2)->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('auth_users');
            $t->dateTime('decided_at')->nullable();
            $t->string('answer')->nullable();
            $t->timestamps();
            $t->index(['branch_id', 'status']);
        });
        Schema::create('purchase_requisition_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('requisition_id')->constrained('purchase_requisitions')->cascadeOnDelete();
            $t->foreignId('part_id')->constrained();
            $t->decimal('qty', 10, 2);
            $t->decimal('estimated_cost', 15, 4)->nullable();
            $t->unique(['requisition_id', 'part_id']);
        });
        Schema::table('purchase_order_lines', fn (Blueprint $t) => $t->foreignId('requisition_line_id')->nullable()->after('job_part_id')->constrained('purchase_requisition_lines')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('purchase_order_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('requisition_line_id'));
        Schema::dropIfExists('purchase_requisition_lines');
        Schema::dropIfExists('purchase_requisitions');
    }
};
