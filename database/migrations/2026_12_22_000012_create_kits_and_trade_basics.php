<?php

use App\Models\NumberSequence;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Service kits, buying units, exchange deposits, special orders and lost sales (docs/product/05-service-kits.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('kind', 10)->default('service'); // service | repair | bundle
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete(); // null = every branch
            $table->string('pricing', 10)->default('add_up'); // add_up | less_pct | one_price
            $table->decimal('less_pct', 5, 2)->default(0);
            $table->boolean('has_levels')->default(false);
            $table->decimal('price_good', 15, 2)->nullable(); // VAT included; the only price when there are no levels
            $table->decimal('price_better', 15, 2)->nullable();
            $table->decimal('price_best', 15, 2)->nullable();
            $table->unsignedInteger('service_km')->nullable();
            $table->unsignedSmallInteger('service_months')->nullable();
            $table->foreignId('box_part_id')->nullable()->constrained('parts')->nullOnDelete(); // packed kits: the box on the shelf
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('kit_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')->constrained('kits')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('type', 10); // part | choose | labour | note
            $table->foreignId('part_id')->nullable()->constrained('parts');
            $table->foreignId('category_id')->nullable()->constrained('part_categories');
            $table->string('find_words', 100)->nullable();
            $table->foreignId('labour_code_id')->nullable()->constrained('labour_codes');
            $table->string('description', 255)->nullable();
            $table->decimal('qty', 10, 2)->default(1); // hours for labour
            $table->boolean('may_swap')->default(false);
        });

        Schema::create('kit_line_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_line_id')->constrained('kit_lines')->cascadeOnDelete();
            $table->string('level', 10); // better | best (good is the line itself)
            $table->foreignId('part_id')->constrained('parts');
            $table->unique(['kit_line_id', 'level']);
        });

        Schema::create('kit_fitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')->constrained('kits')->cascadeOnDelete();
            $table->foreignId('make_id')->constrained('vehicle_makes');
            $table->foreignId('model_id')->nullable()->constrained('vehicle_models');
            $table->foreignId('variant_id')->nullable()->constrained('vehicle_variants');
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable();
        });

        Schema::table('sales_documents', fn (Blueprint $table) => $table->decimal('deposits_total', 15, 2)->default(0)); // exchange deposits: in total_incl, never in sales

        Schema::table('sales_document_lines', function (Blueprint $table) {
            $table->foreignId('kit_id')->nullable()->constrained('kits')->nullOnDelete();
            $table->string('kit_ref', 12)->nullable(); // groups the lines of one kit on one document
            $table->string('kit_name', 150)->nullable(); // as it was called that day
            $table->boolean('kit_swapped')->default(false);
            $table->decimal('deposit_unit', 15, 2)->default(0); // exchange deposit for one, on top of the price
            $table->decimal('qty_waiting', 10, 2)->default(0); // special orders: not here yet, so not kept aside
        });
        Schema::table('job_card_parts', function (Blueprint $table) {
            $table->foreignId('kit_id')->nullable()->constrained('kits')->nullOnDelete();
            $table->string('kit_ref', 12)->nullable();
            $table->string('kit_name', 150)->nullable();
            $table->boolean('kit_swapped')->default(false);
            $table->decimal('amount_excl', 15, 2)->nullable(); // a kit's share of its price, to the cent
            $table->decimal('amount_vat', 15, 2)->nullable();
        });
        Schema::table('job_card_labours', function (Blueprint $table) {
            $table->foreignId('kit_id')->nullable()->constrained('kits')->nullOnDelete();
            $table->string('kit_ref', 12)->nullable();
            $table->string('kit_name', 150)->nullable();
        });
        Schema::table('customer_vehicles', function (Blueprint $table) {
            $table->date('next_service_date')->nullable();
            $table->unsignedInteger('next_service_km')->nullable();
            $table->foreignId('next_service_kit_id')->nullable()->constrained('kits')->nullOnDelete();
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->boolean('sold_by_measure')->default(false);
            $table->decimal('deposit_amount', 15, 2)->default(0); // given back when the old unit comes in
        });
        Schema::create('part_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units_of_measure');
            $table->decimal('factor', 15, 6); // 1 drum = 208 litres
            $table->boolean('is_buying_default')->default(false);
            $table->string('barcode', 50)->nullable();
            $table->unique(['part_id', 'unit_id']);
        });
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->string('buy_unit', 50)->nullable(); // null = bought as it is sold
            $table->decimal('buy_factor', 15, 6)->default(1);
            $table->foreignId('customer_line_id')->nullable()->constrained('sales_document_lines')->nullOnDelete(); // ordered for a customer
        });

        Schema::create('exchange_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('invoice_id')->constrained('sales_documents');
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('part_id')->constrained('parts');
            $table->decimal('qty', 10, 2);
            $table->decimal('unit_amount', 15, 2);
            $table->decimal('amount', 15, 2); // 0 when the old unit came in with the sale
            $table->string('status', 10); // held | returned | released
            $table->foreignId('credit_note_id')->nullable()->constrained('sales_documents')->nullOnDelete();
            $table->foreignId('gl_journal_id')->nullable()->constrained('gl_journals')->nullOnDelete(); // released to income
            $table->date('unit_in_on')->nullable();
            $table->date('unit_out_on')->nullable();
            $table->string('unit_out_to', 150)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });

        Schema::create('special_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('sales_documents');
            $table->foreignId('branch_id')->constrained('branches');
            $table->decimal('deposit', 15, 2)->default(0);
            $table->string('deposit_method', 10)->nullable(); // cash | card | eft
            $table->string('deposit_state', 10)->default('none'); // none | held | used | given_back | kept
            $table->foreignId('received_by')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->string('status', 12)->default('waiting'); // waiting | here | collected | cancelled
            $table->date('here_on')->nullable();
            $table->date('told_on')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });

        Schema::create('lost_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->string('search_text', 150)->nullable();
            $table->string('reason', 20); // not_stocked | out_of_stock | too_expensive | wrong_part | not_found
            $table->decimal('qty', 10, 2)->default(1);
            $table->decimal('price_at_time', 15, 2)->nullable();
            $table->string('vehicle', 150)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('auth_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'created_at']);
            $table->index('part_id');
        });

        // A business that is already working gets the new accounts and number series now; a new one gets them from its seeders.
        if (DB::table('gl_accounts')->exists()) {
            (new ChartOfAccountsSeeder)->tradeBasics();
        }
        if (DB::table('number_sequences')->exists()) {
            NumberSequence::firstOrCreate(['type' => 'kit', 'branch_id' => null],
                ['prefix' => 'KIT', 'include_date' => false, 'date_format' => 'Ymd', 'padding' => 4, 'reset_frequency' => 'never']);
        }
    }

    public function down(): void
    {
        foreach (['lost_sales', 'special_orders', 'exchange_deposits', 'part_units'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_line_id');
            $table->dropColumn(['buy_unit', 'buy_factor']);
        });
        Schema::table('parts', fn (Blueprint $table) => $table->dropColumn(['sold_by_measure', 'deposit_amount']));
        Schema::table('customer_vehicles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('next_service_kit_id');
            $table->dropColumn(['next_service_date', 'next_service_km']);
        });
        foreach (['job_card_labours' => [], 'job_card_parts' => ['kit_swapped', 'amount_excl', 'amount_vat'], 'sales_document_lines' => ['kit_swapped', 'deposit_unit', 'qty_waiting']] as $name => $more) {
            Schema::table($name, function (Blueprint $table) use ($more) {
                $table->dropConstrainedForeignId('kit_id');
                $table->dropColumn(['kit_ref', 'kit_name', ...$more]);
            });
        }
        Schema::table('sales_documents', fn (Blueprint $table) => $table->dropColumn('deposits_total'));
        foreach (['kit_fitments', 'kit_line_options', 'kit_lines', 'kits'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
