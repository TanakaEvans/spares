<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\CashMovement;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\ApPaymentService;
use App\Services\ArReceiptService;
use App\Services\BankFile;
use App\Services\BankService;
use App\Services\CashMovementService;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/07-finance-accounts/7.5-cash-bank-management.md */
class BankStatementTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function id(string $code): int
    {
        return GlAccount::where('account_code', $code)->value('id');
    }

    private function bal(string $code): float
    {
        return round(app(GlPostingService::class)->accountBalance($code), 2);
    }

    private function account(array $more = []): BankAccount
    {
        return BankAccount::create($more + ['name' => 'Cheque account', 'bank_name' => 'FNB', 'account_number' => '62 1234 5678', 'gl_account_id' => $this->id('1120'), 'currency' => 'ZAR', 'is_active' => true]);
    }

    private function day(int $ago): string
    {
        return today()->subDays($ago)->toDateString();
    }

    private function customer(string $name = 'Highway Transport'): Customer
    {
        return Customer::create(['customer_number' => 'C-'.$name, 'name' => $name, 'is_active' => true, 'payment_terms_days' => 30, 'credit_limit' => 90000]);
    }

    private function supplier(string $name = 'Midas'): Supplier
    {
        return Supplier::create(['supplier_number' => 'S-'.$name, 'name' => $name, 'is_active' => true, 'payment_terms_days' => 30]);
    }

    private function received(float $amount, int $ago, ?string $reference = null): CustomerReceipt
    {
        return app(ArReceiptService::class)->postReceipt(Customer::first() ?? $this->customer(), $this->north->id, 'eft', $amount, [], $reference, $this->day($ago), $this->owner->id);
    }

    private function paid(float $amount, int $ago, ?string $run = null, ?Supplier $to = null): SupplierPayment
    {
        return app(ApPaymentService::class)->postPayment($to ?? Supplier::first() ?? $this->supplier(), $this->north->id, 'eft', $amount, [], null, $this->day($ago), $this->owner->id, $run);
    }

    /** @param list<array{0:int,1:string,2:float}> $rows days ago, words, amount */
    private function csv(array $rows, ?float $balance = null, string $name = 'fnb.csv'): UploadedFile
    {
        $at = ($balance ?? 0) - array_sum(array_column($rows, 2));
        $text = "Account:,6212345678\nDate,Description,Amount,Balance\n";
        foreach ($rows as [$ago, $words, $amount]) {
            $at = round($at + $amount, 2);
            $text .= today()->subDays($ago)->format('d/m/Y').",\"{$words}\",{$amount},".($balance === null ? '' : $at)."\n";
        }

        return UploadedFile::fake()->createWithContent($name, $text);
    }

    private function load(BankAccount $account, UploadedFile $file)
    {
        $answer = $this->actingAs($this->owner)->post(route('finance.bank.import.store', $account), ['file' => $file]);
        if ($waiting = session('bank.file')) {
            $answer = $this->post(route('finance.bank.import.columns', $account), ['columns' => $waiting['guess']['columns'], 'dates' => $waiting['guess']['dates']]);
        }

        return $answer;
    }

    private function line(string $words): BankStatementLine
    {
        return BankStatementLine::where('description', 'like', "%{$words}%")->sole();
    }

    private function assertHealthy(): void
    {
        $bad = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->reject(fn ($r) => $r['key'] === 'stock_gl');
        $this->assertSame([], $bad->all());
    }

    public function test_amounts_and_dates_as_banks_write_them(): void
    {
        $f = app(BankFile::class);
        foreach (['1 234,56' => 1234.56, '1,234.56' => 1234.56, '1.234,56' => 1234.56, '(1,234.56)' => -1234.56, '-45.00' => -45.0, '45.00-' => -45.0, 'R 1 200.00 Dr' => -1200.0, '1200 CR' => 1200.0, 'R-12.5' => -12.5, '1,234' => 1234.0,
            '1 234 567' => 1234567.0, '.50' => 0.5, "1\u{a0}000.00" => 1000.0, '+7.10' => 7.1, "\u{2212}7.10" => -7.1, '0.00' => 0.0, '1.234' => 1.23, '1,234,567' => 1234567.0] as $text => $is) {
            $this->assertSame($is, $f->amount((string) $text), (string) $text);
        }
        foreach (['', 'abc', '12 Dec 2026', 'INV-0012', '12/01/2026', '-'] as $text) {
            $this->assertNull($f->amount($text), $text);
        }
        $this->assertSame('d/m/Y', $f->dates(['01/02/2026', '03/02/2026']));
        $this->assertSame('m/d/Y', $f->dates(['01/02/2026', '03/25/2026']));
        $this->assertSame('Ymd', $f->dates(['20260201']));
        $this->assertSame('d M Y', $f->dates(['1 Feb 2026', '12 Mar 2026']));
        $this->assertSame('d/m/y', $f->dates(['31/12/26']));
        $this->assertSame('Y-m-d', $f->dates(['2026/12/31']));
        $this->assertSame('2026-02-01', $f->date('01-02-2026 14:33', 'd/m/Y'));
        $this->assertNull($f->date('31/02/2026', 'd/m/Y'));
        $this->assertNull($f->date('Closing', 'd/m/Y'));
    }

    public function test_a_sheet_is_understood_whatever_its_shape(): void
    {
        $f = app(BankFile::class);
        $read = function (string $text) use ($f) {
            $rows = $f->rows($text);

            return $f->sheet($rows, $f->guess($rows));
        };
        // Newest first, one column for in and one for out, semicolons.
        $s = $read("Transaction Date;Value Date;Description;Debit;Credit;Balance\n03/12/2026;03/12/2026;FEE;12,50;;987,50\n02/12/2026;02/12/2026;DEPOSIT;;1 000,00;1 000,00\n");
        $this->assertSame([-12.5, 1000.0], array_column($s['lines'], 'amount'));
        $this->assertSame([987.5, '2026-12-03'], [$s['balance'], $s['on']]);
        // No names above the columns.
        $s = $read("20261202,1000.00,DEPOSIT JOHN,1000.00\n20261203,-12.50,FEE,987.50\n");
        $this->assertSame(['2026-12-02', 'DEPOSIT JOHN', 1000.0, 987.5], [$s['lines'][0]['date'], $s['lines'][0]['words'], $s['lines'][0]['amount'], $s['balance']]);
        // A column that says which way; a total line below is left out.
        $s = $read("Date,Narrative,Amount,Dr/Cr\n02/12/2026,RENT,5000,DR\n03/12/2026,SALE,100,CR\nTotal,,5100,\n");
        $this->assertSame([-5000.0, 100.0], array_column($s['lines'], 'amount'));
        $this->assertSame([1, null], [$s['left_out'], $s['balance']]);
    }

    public function test_an_ofx_file_loads_by_itself_and_never_twice(): void
    {
        $account = $this->account();
        $this->received(500, 3, 'HIGHWAY');
        $one = fn (string $id, int $ago, string $amount, string $name) => '<STMTTRN><TRNTYPE>OTHER<DTPOSTED>'.today()->subDays($ago)->format('Ymd')."120000[+2]<TRNAMT>{$amount}<FITID>{$id}<NAME>{$name}</STMTTRN>\n";
        $ofx = fn (string $lines, string $balance, string $number = '62123456 78') => UploadedFile::fake()->createWithContent('s.ofx', "OFXHEADER:100\nDATA:OFXSGML\n\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><CURDEF>ZAR<BANKACCTFROM><BANKID>250655<ACCTID>{$number}<ACCTTYPE>CHECKING</BANKACCTFROM><BANKTRANLIST>\n{$lines}</BANKTRANLIST><LEDGERBAL><BALAMT>{$balance}<DTASOF>".today()->format('Ymd').'</LEDGERBAL></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>');
        $first = $one('A1', 3, '500.00', 'EFT Smith &amp; Sons').$one('A2', 2, '-25.00', 'FEE').$one('A3', 2, '-25.00', 'FEE');

        $this->load($account, $ofx($first, '1450.00', '999111'))->assertSessionHasErrors('file');
        $this->assertSame(0, BankStatementLine::count());
        $this->load($account, $ofx($first, '1450.00'))->assertSessionHasNoErrors()->assertSessionHas('success', '3 lines read, 1 found in the books.');
        $this->assertTrue($this->line('Smith & Sons')->reconciled);
        $this->assertSame([1000.0, 1450.0], [(float) $account->refresh()->opening_balance, (float) $account->statement_balance]);

        $this->load($account, $ofx($first, '1450.00'))->assertSessionHasErrors('file'); // the same file
        $this->load($account, $ofx($first.$one('A4', 0, '-10.00', 'SMS FEE'), '1440.00'))->assertSessionHas('success', '1 lines read, 0 found in the books. 3 were here already.');
        $this->assertSame(4, BankStatementLine::count());
        $this->assertSame(0.0, app(BankService::class)->agreement($account->refresh())['missing']);
    }

    public function test_the_columns_are_asked_once_and_remembered(): void
    {
        Storage::fake('local');
        $account = $this->account();
        $this->actingAs($this->owner)->post(route('finance.bank.import.store', $account), ['file' => $this->csv([[5, 'DEPOSIT', 100]], 100)])->assertSessionHasNoErrors();
        $this->assertSame(0, BankStatementLine::count());
        $this->get(route('finance.bank.index'))->assertInertia(fn ($p) => $p->component('Finance/Bank')->where('file.guess.columns', ['date', 'words', 'amount', 'balance'])->where('file.guess.dates', 'd/m/Y')->has('file.rows', 2));
        $this->post(route('finance.bank.import.columns', $account), ['columns' => ['date', 'words', null, 'balance'], 'dates' => 'd/m/Y'])->assertSessionHasErrors('columns');
        $this->post(route('finance.bank.import.columns', $account), ['columns' => ['date', 'words', 'amount', 'balance'], 'dates' => 'd/m/Y'])->assertSessionHasNoErrors();
        $this->assertSame(1, BankStatementLine::count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports/bank'));

        $this->post(route('finance.bank.import.store', $account), ['file' => $this->csv([[4, 'FEE', -5]], 95, 'next.csv')])->assertSessionHas('success'); // not asked again
        $this->assertSame(2, BankStatementLine::count());
        $this->post(route('finance.bank.import.store', $account), ['file' => UploadedFile::fake()->createWithContent('x.csv', "hello\nworld")])->assertSessionHasErrors('file');
    }

    public function test_it_finds_what_is_sure_and_only_offers_the_rest(): void
    {
        $account = $this->account();
        $far = $this->received(700, 40); // the number is in the words of the bank, long after
        $this->received(250, 6);
        $this->received(300, 6);
        $this->received(300, 5); // two of the same: not sure
        $run = [$this->paid(100, 4, 'RUN-1', $this->supplier('Midas')), $this->paid(60, 4, 'RUN-1', $this->supplier('Goldwagen'))];
        $this->load($account, $this->csv([[8, "EFT {$far->receipt_number} HIGHWAY", 700], [5, 'CREDIT TRANSFER', 250], [4, 'CREDIT 300', 300], [3, 'BULK PAYMENT', -160], [2, 'MONTHLY FEE', -45]], 1500))
            ->assertSessionHas('success', '5 lines read, 3 found in the books.');

        $this->assertSame($far->gl_journal_id, $this->line($far->receipt_number)->journalLines->first()->journal_id);
        $this->assertTrue($this->line('CREDIT TRANSFER')->reconciled);
        $this->assertEqualsCanonicalizing(array_map(fn ($p) => $p->gl_journal_id, $run), $this->line('BULK')->journalLines->pluck('journal_id')->all());
        $this->get(route('finance.bank.index'))->assertInertia(fn ($p) => $p->has('lines.data', 2)->where('lines.data.0.words', 'CREDIT 300')->has('lines.data.0.offer.ids', 1)->where('lines.data.1.offer', null)
            ->where('lines.data.1.last_time.gl_account_id', $this->id('6500')));

        // One press: yes. Then it is used, and can be opened again.
        $line = $this->line('CREDIT 300');
        $ids = app(BankService::class)->offers($account, collect([$line->load('bankAccount')]))[$line->id]['ids'];
        $this->post(route('finance.bank.match', $line), ['ids' => $ids])->assertSessionHasNoErrors();
        $this->post(route('finance.bank.match', $this->line('MONTHLY')), ['ids' => $ids])->assertSessionHasErrors('match');
        $this->post(route('finance.bank.unmatch', $line))->assertSessionHasNoErrors();
        $this->post(route('finance.bank.match', $this->line('MONTHLY')), ['ids' => $ids])->assertSessionHasErrors('match'); // 300 is not 45
        $this->assertFalse($line->refresh()->reconciled);
    }

    public function test_a_cancelled_entry_is_never_matched(): void
    {
        $account = $this->account();
        $journal = GlJournal::find($this->received(250, 6)->gl_journal_id);
        app(GlPostingService::class)->reverse($journal, 'Wrong', $this->owner->id);
        $this->load($account, $this->csv([[5, 'CREDIT', 250]], 250))->assertSessionHas('success', '1 lines read, 0 found in the books.');
        $this->assertSame(0, app(BankService::class)->inBooks($account)->count());
    }

    public function test_card_sales_of_a_day_and_what_the_machine_kept(): void
    {
        $account = $this->account();
        $sales = collect([$this->sale($this->north, 1, 'card'), $this->sale($this->north, 2, 'card')]);
        $total = round($sales->sum(fn ($s) => (float) $s->total_incl), 2);
        $kept = round($total * 0.03, 2);
        $this->load($account, $this->csv([[0, 'SPEEDPOINT', round($total - $kept, 2)]], 5000))->assertSessionHas('success', '1 lines read, 0 found in the books.');
        $line = $this->line('SPEEDPOINT');
        $offer = app(BankService::class)->offers($account, collect([$line]))[$line->id];
        $this->assertSame([2, $kept], [count($offer['ids']), $offer['short']]);

        $this->post(route('finance.bank.match', $line), ['ids' => $offer['ids']])->assertSessionHasErrors('match');
        $this->post(route('finance.bank.match', $line), ['ids' => $offer['ids'], 'rest_is_cost' => true])->assertSessionHasNoErrors();
        $this->assertSame($kept, $this->bal('6500'));
        $this->assertSame(round($total - $kept, 2), $this->bal('1120'));
        $this->assertCount(3, $line->journalLines()->get());
    }

    public function test_what_is_missing_is_written_down_on_the_day_of_the_bank(): void
    {
        $account = $this->account();
        $customer = $this->customer();
        $supplier = $this->supplier();
        app(CashMovementService::class)->owner('opening', $this->north->id, 5000, $this->id('1110'), $this->owner);
        $this->load($account, $this->csv([[9, 'EFT HIGHWAY', 900], [8, 'SERVICE FEE 0812', -45], [7, 'MIDAS PAYMENT', -200], [6, 'CASH DEPOSIT', 1000], [5, 'INTEREST', 3.21], [4, 'TRANSFER SAVINGS', -500], [3, 'J OWNER', -100], [2, 'SERVICE FEE 0912', -46]], 1012.21))->assertSessionHasNoErrors();
        $say = fn (string $words, array $data) => $this->post(route('finance.bank.write-down', $this->line($words)), $data)->assertSessionHasNoErrors();
        $this->post(route('finance.bank.write-down', $this->line('EFT HIGHWAY')), ['what' => 'customer'])->assertSessionHasErrors('customer_id');
        $this->post(route('finance.bank.write-down', $this->line('EFT HIGHWAY')), ['what' => 'supplier', 'supplier_id' => $supplier->id])->assertSessionHasErrors('what'); // money that came in

        $say('EFT HIGHWAY', ['what' => 'customer', 'customer_id' => $customer->id]);
        $say('SERVICE FEE 0812', ['what' => 'expense', 'gl_account_id' => $this->id('6500'), 'payee' => 'FNB']);
        $say('MIDAS', ['what' => 'supplier', 'supplier_id' => $supplier->id]);
        $say('CASH DEPOSIT', ['what' => 'takings']);
        $say('INTEREST', ['what' => 'other']);
        $say('TRANSFER', ['what' => 'own', 'place_id' => $this->id('1130')]);
        $say('J OWNER', ['what' => 'owner']);

        $this->assertSame($this->day(9), CustomerReceipt::sole()->receipt_date->toDateString());
        $this->assertSame([45.0, 'bank', $this->day(8)], [(float) Expense::sole()->total, Expense::sole()->paid_from, Expense::sole()->expense_date->toDateString()]);
        $this->assertSame(['between', 'owner_out'], CashMovement::whereIn('type', ['between', 'owner_out'])->orderBy('id')->pluck('type')->all());
        $this->assertSame($this->day(6), CashMovement::where('type', 'bank_takings')->sole()->journal->journal_date->toDateString());
        $this->assertSame([500.0, 3.21, 4000.0], [$this->bal('1130'), $this->bal('4800'), $this->bal('1110')]);

        // The next time the bank uses these words, it is filled in.
        $this->assertSame([$this->id('6500'), 'FNB'], array_values(array_intersect_key(app(BankService::class)->lastTime($this->line('SERVICE FEE 0912')), ['gl_account_id' => 1, 'payee' => 1])));
        $say('SERVICE FEE 0912', ['what' => 'expense', 'gl_account_id' => $this->id('6500'), 'payee' => 'FNB']);
        $this->assertSame(1012.21, $this->bal('1120'));
        $this->assertHealthy();

        // All is found: finish, and it is closed.
        $now = app(BankService::class)->agreement($account->refresh());
        $this->assertSame([1012.21, 1012.21, 0, 0.0, 0.0, 0.0, true], [$now['bank'], $now['books'], $now['open_count'], $now['waiting'], $now['start'], $now['missing'], $now['can_finish']]);
        $this->post(route('finance.bank.finish', $account))->assertSessionHasNoErrors();
        $this->assertSame($this->day(2), $account->refresh()->reconciled_to->toDateString());
        $this->assertTrue(AuditLog::where('action', 'money.bank_finished')->exists());
        $this->post(route('finance.bank.unmatch', $this->line('INTEREST')))->assertSessionHasErrors('match');
        $this->post(route('finance.bank.lines.store', $account), ['txn_date' => $this->day(5), 'description' => 'Late', 'amount' => 5])->assertSessionHasErrors('txn_date');
    }

    public function test_every_difference_has_a_name_and_together_they_are_the_whole(): void
    {
        $account = $this->account();
        app(GlPostingService::class)->post('opening', $this->day(60), 'Before', [['account' => '1120', 'debit' => 800], ['account' => '3300', 'credit' => 800]], branch: $this->north->id);
        $this->received(111, 15); // in our books before the first statement, at the bank after it
        $this->received(222, 6); // not at the bank yet
        $this->load($account, $this->csv([[12, 'EFT', 111], [5, 'FEE', -30]], 1000))->assertSessionHasNoErrors();
        $sum = function () use ($account) {
            $n = app(BankService::class)->agreement($account->refresh());
            $this->assertSame($n['bank'], round($n['books'] + $n['open'] - $n['waiting'] + $n['later'] + $n['start'] + $n['missing'], 2));

            return $n;
        };
        $this->assertSame([1000.0, -30.0, 0.0], [$sum()['bank'], $sum()['open'], $sum()['missing']]);
        $this->assertSame(119.0, $sum()['start']); // the bank had 919 before, our books 800
        $this->assertFalse($sum()['can_finish']);

        $this->load($account, $this->csv([[1, 'EFT', 222]], 1300, 'later.csv')); // 78 is missing in between
        $this->assertSame(78.0, $sum()['missing']);
        $this->post(route('finance.bank.finish', $account))->assertSessionHasErrors('finish');

        // Take it back: everything as it was.
        $this->delete(route('finance.bank.import.take-back', $account->loads()->latest('id')->first()))->assertSessionHasNoErrors();
        $this->assertSame([1000.0, 222.0, 2], [$sum()['bank'], $sum()['waiting'], BankStatementLine::count()]);
        $this->post(route('finance.bank.write-down', $this->line('FEE')), ['what' => 'expense', 'gl_account_id' => $this->id('6500')])->assertSessionHasNoErrors();
        $this->delete(route('finance.bank.import.take-back', $account->loads()->sole()))->assertSessionHasErrors('file');
        $this->assertTrue($sum()['can_finish']);
    }

    public function test_who_may_and_without_the_switch(): void
    {
        $account = $this->account();
        $this->load($account, $this->csv([[3, 'FEE', -30], [2, 'IN', 40]], 100));
        $this->actingAs($this->person('Cashier'))->get(route('finance.bank.index'))->assertForbidden();
        $this->post(route('finance.bank.write-down', $this->line('FEE')), ['what' => 'expense', 'gl_account_id' => $this->id('6500')])->assertForbidden();
        $this->actingAs($this->person('Accountant'))->get(route('finance.bank.index', ['tab' => 'waiting']))->assertOk();

        $this->setSetting('feature.money.bank_import', false);
        $this->actingAs($this->owner)->get(route('finance.bank.index'))->assertInertia(fn ($p) => $p->where('mayImport', false)->has('lines.data', 2));
        $this->post(route('finance.bank.import.store', $account), ['file' => $this->csv([[1, 'X', 1]])])->assertForbidden();
        $this->received(12, 1);
        $this->post(route('finance.bank.lines.store', $account), ['txn_date' => $this->day(1), 'description' => 'Typed', 'amount' => 12])->assertSessionHas('success', 'Saved, and found in the books.');
        $this->post(route('finance.bank.store'), ['name' => 'Again', 'gl_account_id' => $this->id('1120')])->assertSessionHasErrors('gl_account_id');
        $this->get(route('finance.bank.lines.search', ['line' => $this->line('IN'), 'q' => '']))->assertOk()->assertJsonCount(0, 'entries');
    }
}
