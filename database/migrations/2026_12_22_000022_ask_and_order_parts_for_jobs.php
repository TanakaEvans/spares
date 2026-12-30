<?php

use App\Models\NumberSequence;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Parts for jobs (docs/product/06-workshop-pro.md §6.7): asked for, kept aside, ordered, bought nearby, brought by the customer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_card_parts', function (Blueprint $table) {
            $table->foreignId('part_id')->nullable()->change(); // the customer's own part is not on our list
            $table->decimal('qty_kept', 10, 2)->default(0); // on our shelf, kept aside for this job
            $table->foreignId('asked_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->dateTime('wanted_at')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->foreignId('transfer_id')->nullable()->constrained('stock_transfers')->nullOnDelete(); // another branch sends it
            $table->index('status');
        });
        Schema::table('purchase_order_lines', fn (Blueprint $table) => $table->foreignId('job_part_id')->nullable()->constrained('job_card_parts')->nullOnDelete());

        // A business that is already working gets the number series now; a new one gets it from its seeder.
        if (DB::table('number_sequences')->exists()) {
            NumberSequence::firstOrCreate(['type' => 'job_part', 'branch_id' => null],
                ['prefix' => 'JP', 'include_date' => false, 'date_format' => 'Ymd', 'padding' => 4, 'reset_frequency' => 'never']);
        }
    }

    public function down(): void
    {
        Schema::table('purchase_order_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('job_part_id'));
        Schema::table('job_card_parts', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('transfer_id');
            $table->dropConstrainedForeignId('asked_by');
            $table->dropColumn(['qty_kept', 'wanted_at', 'arrived_at']);
        });
    }
};
