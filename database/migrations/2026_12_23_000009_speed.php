<?php

use App\Services\OpenInvoices;
use App\Services\PartWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** docs/operations/speed-and-size.md */
return new class extends Migration
{
    private const INDEXES = [
        'sales_documents' => [['branch_id', 'document_type', 'document_date', 'id'], ['document_type', 'document_date', 'id', 'branch_id', 'status', 'customer_id', 'document_number'], ['customer_id', 'document_type', 'document_date']],
        'gl_journals' => [['branch_id', 'journal_date']],
        'customer_receipts' => [['branch_id', 'receipt_date'], ['receipt_date'], ['customer_id', 'amount', 'allocated', 'branch_id']],
        'sales_payments' => [['method', 'settled', 'document_id', 'amount']],
        'receipt_allocations' => [['document_id', 'amount']],
        'stock_levels' => [['branch_id', 'qty_on_hand', 'part_id']],
        'parts' => [['deleted_at', 'part_number']],
        'customers' => [['is_active', 'name', 'customer_number', 'phone', 'deleted_at']],
    ];

    /** Named by us: the name that would be made of all columns is too long. */
    private static function name(string $table, array $columns): string
    {
        return 'speed_'.substr(md5($table.implode($columns)), 0, 12);
    }

    public function up(): void
    {
        // What each account moved on a day. A day without summed_at is read from the entries themselves.
        Schema::create('gl_days', function (Blueprint $t) {
            $t->date('day')->primary();
            $t->dateTime('summed_at')->nullable();
        });
        Schema::create('gl_day_totals', function (Blueprint $t) {
            $t->date('day');
            $t->unsignedBigInteger('branch_id')->default(0); // 0: an entry of no branch
            $t->unsignedBigInteger('account_id');
            $t->decimal('debit', 17, 2);
            $t->decimal('credit', 17, 2);
            $t->decimal('amount_fc', 17, 2)->default(0);
            $t->primary(['day', 'branch_id', 'account_id']);
            $t->index(['account_id', 'branch_id', 'day']);
        });
        // All words and numbers by which a part is found (App\Services\PartWords).
        // A shop that comes from the first version has them already.
        if (! Schema::hasTable('part_terms')) {
            Schema::create('part_terms', function (Blueprint $t) {
                $t->string('term', 40);
                $t->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
                $t->primary(['term', 'part_id']);
                $t->index(['part_id', 'term']);
            });
            Schema::create('part_words', function (Blueprint $t) {
                $t->unsignedBigInteger('part_id')->primary();
                $t->dateTime('made_at');
                $t->foreign('part_id')->references('id')->on('parts')->cascadeOnDelete();
            });
        }
        PartWords::catchUp(); // or nothing is found until tonight
        // Work behind the screen, and how far it is.
        Schema::create('long_works', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->foreignId('user_id')->constrained('auth_users')->cascadeOnDelete();
            $t->string('route', 100);
            $t->longText('asked');
            $t->string('status', 10)->default('waiting'); // waiting, busy, done, failed
            $t->text('words')->nullable();
            $t->text('link')->nullable();
            $t->string('file', 100)->nullable();
            $t->string('file_name', 150)->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
        });
        // An account sale that is paid up, so that it need not be added up again (App\Services\OpenInvoices).
        Schema::table('sales_payments', fn (Blueprint $t) => $t->boolean('settled')->default(false));
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $t) use ($indexes) {
                foreach ($indexes as $columns) {
                    $t->index($columns, self::name($t->getTable(), $columns));
                }
            });
        }
        OpenInvoices::check();
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $t) use ($indexes) {
                foreach ($indexes as $columns) {
                    $t->dropIndex(self::name($t->getTable(), $columns));
                }
            });
        }
        Schema::table('sales_payments', fn (Blueprint $t) => $t->dropColumn('settled'));
        Schema::dropIfExists('long_works');
        Schema::dropIfExists('part_words');
        Schema::dropIfExists('part_terms');
        Schema::dropIfExists('gl_day_totals');
        Schema::dropIfExists('gl_days');
    }
};
