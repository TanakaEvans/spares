<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\GlAccount;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemRoute;
use App\Services\AccountantFiles;
use App\Services\ApPaymentService;
use App\Services\ArReceiptService;
use App\Services\BalancesAt;
use App\Services\GlPostingService;
use App\Services\LedgerReportService;
use App\Services\MonthPack;
use App\Services\PermissionList;
use App\Services\PermissionUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;
use ZipArchive;

/** docs/modules/07-finance-accounts/7.12-for-the-accountant.md */
class AccountantExportTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function day(int $ago): string
    {
        return today()->subDays($ago)->toDateString();
    }

    /** Sales, money received, a bill, a payment, and an entry that was undone. */
    private function trade(): void
    {
        $gl = app(GlPostingService::class);
        $this->sale($this->north, 2);
        $this->sale($this->south, 1, 'card');
        $this->sale($this->north, 5, 'account');
        app(ArReceiptService::class)->postReceipt($this->customer, $this->north->id, 'eft', 200, [], null, $this->day(0), $this->owner->id);
        $supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => '=Midas', 'is_active' => true, 'payment_terms_days' => 30]);
        $this->actingAs($this->owner)->post(route('finance.expenses.store'), ['branch_id' => $this->north->id, 'gl_account_id' => GlAccount::where('account_code', '6800')->value('id'), 'total' => 230, 'vat_amount' => 30, 'paid_from' => 'later', 'supplier_id' => $supplier->id, 'expense_date' => $this->day(40), 'due_date' => $this->day(35)])->assertSessionHasNoErrors();
        app(ApPaymentService::class)->postPayment($supplier, $this->north->id, 'eft', 100, [], null, $this->day(3), $this->owner->id);
        $gl->reverse($gl->post('manual', $this->day(5), 'Wrong', [['account' => '6500', 'debit' => 77], ['account' => '1120', 'credit' => 77]], branch: $this->north->id), 'Wrong', $this->owner->id);
    }

    /** @return list<list<string>> */
    private function rows(string $path): array
    {
        $rows = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        unlink($path);

        return $rows;
    }

    public function test_the_journals_of_every_layout_add_up_to_the_trial_balance(): void
    {
        $this->trade();
        GlAccount::where('account_code', '1120')->update(['export_code' => '8400001']);
        $books = [];
        foreach (app(LedgerReportService::class)->balancesByAccount($this->day(60), $this->day(0)) as $id => $b) {
            if (($net = round($b['debit'] - $b['credit'], 2)) != 0.0) {
                $books[GlAccount::find($id)->account_code] = $net;
            }
        }
        ksort($books);
        $files = app(AccountantFiles::class);
        foreach ([true, false] as $perDay) {
            foreach (['plain' => [3, 5, 6], 'sage' => [3, 6, 7], 'pastel' => [3, 6, null], 'xero' => [3, 5, null]] as $layout => [$account, $in, $out]) {
                $rows = $this->rows($files->journals($layout, $this->day(60), $this->day(0), $perDay));
                $heading = $layout === 'pastel' ? null : array_shift($rows);
                $sums = $entries = [];
                foreach ($rows as $r) {
                    $this->assertCount(['plain' => 9, 'sage' => 12, 'pastel' => 18, 'xero' => 6][$layout], $r);
                    $code = $r[$account] === '8400001' ? '1120' : ($layout === 'pastel' ? substr($r[$account], 0, 4) : $r[$account]);
                    $amount = (float) $r[$in] - ($out === null ? 0 : (float) $r[$out]);
                    $sums[$code] = round(($sums[$code] ?? 0) + $amount, 2);
                    $key = $r[['plain' => 1, 'sage' => 0, 'pastel' => 4, 'xero' => 0][$layout]];
                    $entries[$key] = round(($entries[$key] ?? 0) + $amount, 2);
                }
                $sums = array_filter($sums, fn ($v) => $v != 0.0);
                ksort($sums);
                $this->assertEquals($books, $sums, "{$layout} ".($perDay ? 'per day' : 'every entry'));
                $this->assertSame([0.0], array_values(array_unique(array_map(fn ($v) => $v + 0.0, $entries))), "{$layout}: every entry balances");
                if ($layout === 'sage') {
                    $this->assertSame(['Reference', 'Date', 'Description', 'Nominal Code', 'Details', 'Include on VAT/Tax Return?', 'Debit', 'Credit'], array_slice($heading, 0, 8));
                    $this->assertMatchesRegularExpression('#^\d\d/\d\d/\d{4}$#', $rows[0][1]);
                }
                if ($layout === 'pastel') {
                    $this->assertSame(['G', 7], [$rows[0][2], strlen($rows[0][3])]);
                    $this->assertLessThanOrEqual(8, max(array_map(fn ($r) => strlen($r[4]), $rows)));
                    $this->assertLessThanOrEqual(36, max(array_map(fn ($r) => mb_strlen($r[5]), $rows)));
                }
                if ($layout === 'xero') {
                    $this->assertSame('Tax Exempt', $rows[0][4]);
                }
            }
        }
    }

    public function test_a_long_file_is_split_between_entries(): void
    {
        $gl = app(GlPostingService::class);
        foreach (range(1, 151) as $n) {
            $gl->post('manual', $this->day(1), "Entry {$n}", [['account' => '6500', 'debit' => $n], ['account' => '1120', 'credit' => $n]], branch: $this->north->id);
        }
        $path = app(AccountantFiles::class)->journals('xero', $this->day(1), $this->day(1), false);
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertSame(2, $zip->numFiles);
        $this->assertCount(301, explode("\r\n", trim($zip->getFromIndex(0))));
        $this->assertCount(3, explode("\r\n", trim($zip->getFromIndex(1))));
        $zip->close();
        unlink($path);
    }

    public function test_who_owes_is_as_it_was_and_always_the_balance_sheet(): void
    {
        $this->trade();
        $gl = app(GlPostingService::class);
        $at = app(BalancesAt::class);
        $today = $at->customers($this->day(0));
        $this->assertSame(round($gl->accountBalance('1210'), 2), $today['totals']['total']);
        $this->assertSame(round($this->customer->arBalance(), 2), $today['rows'][0]['total']);
        $this->assertSame(0.0, $at->customers($this->day(1))['totals']['total']); // before the sale

        $this->assertSame([130.0, 'S-1'], [$at->suppliers($this->day(0))['totals']['total'], $at->suppliers($this->day(0))['rows'][0]['number']]);
        $then = $at->suppliers($this->day(10))['rows'][0]; // before we paid something
        $this->assertSame([0.0, 230.0, 230.0], [$then['current'], $then['b30'], $then['total']]);
        $this->assertSame(130.0, $at->suppliers($this->day(0))['rows'][0]['b60']);
        $this->assertSame(230.0, $at->suppliers($this->day(37))['rows'][0]['current']); // not due yet

        $gl->post('manual', $this->day(0), 'By hand', [['account' => '1210', 'debit' => 9], ['account' => '4800', 'credit' => 9]], branch: $this->north->id, fromSubLedger: true);
        $this->assertSame(round($gl->accountBalance('1210'), 2), $at->customers($this->day(0))['totals']['total']);
        $this->assertContains('Entries by hand', array_column($at->customers($this->day(0))['rows'], 'name'));
    }

    public function test_the_month_pack_has_everything_and_leaves_nothing_behind(): void
    {
        $this->trade();
        $answer = $this->actingAs($this->owner)->get(route('finance.accountant.download.pack', ['from' => $this->day(60), 'to' => $this->day(0)]))->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($answer->getFile()->getPathname()));
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        sort($names);
        $this->assertSame(['1 Reports.pdf', '2 Profit and loss.csv', '3 Balance sheet.csv', '4 Trial balance.csv', '5 VAT.csv', '6 Who owes us.csv', '7 Whom we owe.csv', '8 Journals.csv', '9 Accounts.csv'], $names);
        $this->assertStringStartsWith('%PDF', $zip->getFromName('1 Reports.pdf'));
        $this->assertStringContainsString("'=Midas", $zip->getFromName('7 Whom we owe.csv')); // not a formula
        $zip->close();
        unlink($answer->getFile()->getPathname());
        $this->assertSame([], glob(storage_path('app/private/{month-pack,accountant}-*'), GLOB_BRACE));
        $this->assertTrue(AuditLog::where('action', 'money.for_accountant')->exists());

        $this->setSetting('feature.money.vat', false);
        $this->assertNull(app(MonthPack::class)->figures($this->day(60), $this->day(0))['vat']);
        $this->get(route('finance.accountant.download.pack', ['from' => $this->day(0), 'to' => $this->day(9)]))->assertSessionHasErrors('to');
    }

    public function test_their_numbers_are_kept_and_the_lists_download(): void
    {
        $this->trade();
        $bank = GlAccount::where('account_code', '1120')->first();
        $this->actingAs($this->owner)->put(route('finance.accountant.codes'), ['codes' => [$bank->id => '=1+1']])->assertSessionHasErrors("codes.{$bank->id}");
        $this->put(route('finance.accountant.codes'), ['codes' => [$bank->id => '8400/000']])->assertSessionHasNoErrors();
        $this->assertSame('8400/000', $bank->refresh()->export_code);
        $this->get(route('finance.accountant.index'))->assertInertia(fn ($p) => $p->component('Finance/Accountant')->has('accounts')->where('files', true));
        $time = ['from' => $this->day(30), 'to' => $this->day(0)];
        $list = $this->get(route('finance.accountant.download.people', $time + ['layout' => 'plain', 'who' => 'customers']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Account Customer', $list);
        $this->assertStringContainsString(number_format($this->customer->arBalance(), 2, '.', ''), $list);
        $this->assertStringContainsString('*ContactName', $this->get(route('finance.accountant.download.people', $time + ['layout' => 'xero', 'who' => 'suppliers']))->streamedContent());
        $this->get(route('finance.accountant.download.journals', $time + ['layout' => 'word', 'each' => 'day']))->assertSessionHasErrors('layout');
    }

    public function test_the_accountant_outside_sees_the_books_and_changes_nothing(): void
    {
        $role = Role::where('name', 'Outside accountant')->firstOrFail();
        foreach ($role->systemRoutes()->pluck('name') as $name) {
            $route = Route::getRoutes()->getByName($name);
            if ($route && ! in_array($name, ['branch.all', 'branch.company'], true)) { // that one only chooses what is on the screen; names without a route are abilities, like seeing cost
                $this->assertContains('GET', $route->methods(), "{$name} can save something");
            }
        }
        $this->actingAs($this->person('Outside accountant'));
        foreach (['finance.today', 'finance.accountant.index', 'finance.bank.index', 'finance.vat.index', 'finance.journals.index', 'finance.reports.balance-sheet', 'finance.reports.trial-balance', 'finance.expenses.index', 'finance.receipts.index', 'sales.invoices.index', 'purchasing.invoices.index', 'customers.index', 'suppliers.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->post(route('finance.journals.store'))->assertForbidden();
        $this->put(route('finance.accountant.codes'), ['codes' => [1 => '1']])->assertForbidden();
        $this->get(route('sales.pos'))->assertForbidden();
        $lines = collect(app(PermissionList::class)->for($role, $this->owner))->flatMap(fn ($g) => $g['lines']);
        $this->assertSame('yes', $lines->first(fn ($l) => str_starts_with($l['label'], 'Look at the books'))['has']);

        // A shop that was there before gets the role with the update, once.
        $role->systemRoutes()->detach();
        $role->forceDelete();
        SystemRoute::where('name', 'like', 'finance.accountant.%')->delete();
        app(PermissionUpdater::class)->addNew();
        $this->assertTrue(Role::where('name', 'Outside accountant')->exists());

        // Without the right to see cost there are no files.
        $this->actingAs($by = $this->person('Accountant'));
        $by->roles()->first()->systemRoutes()->detach(SystemRoute::where('name', 'see.cost')->value('id'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($by->fresh())->get(route('finance.accountant.download.pack', ['from' => $this->day(1), 'to' => $this->day(0)]))->assertForbidden();
    }

    public function test_prints_carry_the_name_of_the_shop(): void
    {
        $company = \App\Models\Company::first();
        $company->update(['trading_name' => 'Name On The Door']);
        $identity = app(\App\Services\DocumentIdentityService::class)->for();
        $this->assertStringContainsString('Name On The Door', view('print.list', ['identity' => $identity, 'title' => 'Parts', 'headers' => ['A'], 'rows' => [], 'generatedAt' => ''])->render());
        $this->assertStringContainsString('Name On The Door', view('print.month-pack', ['identity' => $identity] + app(MonthPack::class)->figures($this->day(1), $this->day(0)))->render());
        $this->get(route('verify.document', ['d' => 'x', 's' => 'y']))->assertSee('Name On The Door');
    }
}
