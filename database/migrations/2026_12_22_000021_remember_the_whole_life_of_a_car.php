<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_vehicles', fn (Blueprint $table) => $table->date('licence_expiry')->nullable());
        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('comeback_of_id')->nullable()->constrained('job_cards')->nullOnDelete();
            $table->boolean('comeback_answered')->default(false); // somebody said yes or no to "is it back for the same problem?"
            $table->string('no_charge_reason', 255)->nullable(); // filled: the customer pays nothing for this job
            $table->string('odometer_reason', 255)->nullable(); // why the kilometres are lower than last time
        });
        Schema::table('sales_documents', fn (Blueprint $table) => $table->foreignId('vehicle_id')->nullable()->constrained('customer_vehicles')->nullOnDelete());
        Schema::table('warranty_claims', fn (Blueprint $table) => $table->foreignId('job_card_part_id')->nullable()->constrained('job_card_parts')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('warranty_claims', fn (Blueprint $table) => $table->dropConstrainedForeignId('job_card_part_id'));
        Schema::table('sales_documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('vehicle_id'));
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('comeback_of_id');
            $table->dropColumn(['comeback_answered', 'no_charge_reason', 'odometer_reason']);
        });
        Schema::table('customer_vehicles', fn (Blueprint $table) => $table->dropColumn('licence_expiry'));
    }
};
