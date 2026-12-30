<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\LoyaltyEntry;
use App\Models\NotificationDelivery;
use App\Models\NotificationRoute;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\SystemRoute;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\Health\HealthCheckRunner;
use App\Services\LabelService;
use App\Services\MoneyDayWork;
use App\Services\NotificationRouterService;
use App\Services\PasswordPolicy;
use App\Services\ReminderService;
use App\Services\ReportService;
use App\Services\SalesPostingService;
use App\Services\SettingsService;
use App\Services\SpecialOrderService;
use App\Services\StockLedgerService;
use App\Services\SupplierInvoiceService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\FinancialPeriodSeeder;
use Database\Seeders\NumberSequenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A setting that is shown must do what it says: each test changes it and looks at the result. */
class SettingsTakeEffectTest extends TestCase
{
    use RefreshDatabase;

    private SettingsService $settings;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = app(SettingsService::class);
        $role = Role::firstOrCreate(['name' => 'Superuser'], ['description' => 'All access']);
        $this->admin = User::factory()->create(['password_changed_at' => now()]);
        $this->admin->roles()->attach($role->id);
    }

    private function mail(array $identity = []): DocumentMail
    {
        return new DocumentMail('Invoice', 'Hello', 'Here is your invoice.', $identity + ['name' => 'Harare Spares', 'trading_name' => null, 'email' => 'shop@example.test']);
    }

    public function test_email_name_and_address_and_where_answers_go(): void
    {
        $envelope = $this->mail()->envelope();
        $this->assertSame('Harare Spares', $envelope->from->name, 'the shop\'s own name until another is chosen');
        $this->assertSame('shop@example.test', $envelope->replyTo[0]->address);

        $this->settings->set('comms.email_from_name', 'Harare Spares Accounts');
        $this->setSetting('comms.email_from_address', 'accounts@example.test');
        $envelope = $this->mail(['email' => 'not an address'])->envelope();
        $this->assertSame(['Harare Spares Accounts', 'accounts@example.test'], [$envelope->from->name, $envelope->from->address]);
        $this->assertSame([], $envelope->replyTo);

        // Saving the screen as it stands chooses nothing.
        $this->setSetting('comms.email_from_address', '');
        $this->actingAs($this->admin)->put(route('admin.settings.update'), ['values' => ['comms.email_from_name' => '']])->assertSessionHasNoErrors()->assertSessionHas('success');
        $envelope = $this->mail()->envelope();
        $this->assertSame(['Harare Spares', config('mail.from.address')], [$envelope->from->name, $envelope->from->address]);
    }

    public function test_sms_switch_and_highest_number_a_month(): void
    {
        NotificationRoute::create(['event_key' => 'workshop.job_completed', 'channel' => 'sms', 'recipient_type' => 'user', 'recipient_id' => $this->admin->id]);
        $fire = function () {
            app(NotificationRouterService::class)->fire('workshop.job_completed', ['title' => 'Ready']);

            return NotificationDelivery::latest('id')->first();
        };
        $this->settings->set('comms.sms_enabled', false);
        $this->assertSame('skipped', $fire()->status);
        $this->settings->set('comms.sms_enabled', true);
        $this->setSetting('notifications.sms_monthly_cap', 1);
        $this->assertSame('queued', $fire()->status);
        $last = $fire();
        $this->assertSame('skipped', $last->status);
        $this->assertStringContainsString('(1)', $last->error);
    }

    public function test_password_rules(): void
    {
        $passes = fn (string $p) => validator(['p' => $p], ['p' => app(PasswordPolicy::class)->rule()])->passes();
        $this->settings->set('security.password_min_length', 8);
        $this->settings->set('security.password_require_number', false);
        $this->settings->set('security.password_require_mixed_case', false);
        $this->assertTrue($passes('abcdefgh'));
        $this->settings->set('security.password_min_length', 9);
        $this->assertFalse($passes('abcdefgh'));
        $this->settings->set('security.password_require_number', true);
        $this->assertFalse($passes('abcdefghij'));
        $this->settings->set('security.password_require_mixed_case', true);
        $this->assertFalse($passes('abcdefghi1'));
        $this->assertTrue($passes('Abcdefghi1'));
    }

    public function test_the_small_screens_check_values_and_accept_only_their_own(): void
    {
        $this->actingAs($this->admin);
        $this->put(route('admin.password-policy.update'), ['values' => ['security.password_min_length' => 'long']])->assertSessionHasErrors('values.security.password_min_length');
        $this->put(route('admin.password-policy.update'), ['values' => ['tax.vat_rate_default' => 1]])->assertSessionHasErrors('values.tax.vat_rate_default');
        $this->put(route('admin.password-policy.update'), ['values' => ['security.password_min_length' => 11]])->assertSessionHasNoErrors();
        $this->assertSame(11, $this->settings->get('security.password_min_length'));
    }

    public function test_back_to_the_starting_value_is_written_down(): void
    {
        $start = $this->settings->get('sales.quote_expiry_days');
        $this->settings->set('sales.quote_expiry_days', 3);
        $this->actingAs($this->admin)->delete(route('admin.settings.revert'), ['key' => 'sales.quote_expiry_days'])->assertSessionHasNoErrors();
        $this->assertSame($start, app(SettingsService::class)->get('sales.quote_expiry_days'));
        $this->assertSame(2, AuditLog::where('action', 'setting.changed')->count());
    }

    public function test_settings_without_effect_are_not_shown(): void
    {
        $shown = array_column($this->settings->all(), 'key');
        $this->assertSame([], array_values(array_intersect($shown, config('settings_owners.without_effect'))));
    }

    public function test_difference_allowed_on_a_supplier_invoice(): void
    {
        $invoices = app(SupplierInvoiceService::class);
        $this->settings->set('purchasing.invoice_match_tolerance_pct', 2);
        $this->settings->set('purchasing.invoice_match_min_amount', 25);
        $this->assertSame(25.0, $invoices->allowedDifference(100));
        $this->assertSame(40.0, $invoices->allowedDifference(2000));
        $this->settings->set('purchasing.invoice_match_min_amount', 0);
        $this->assertSame(2.0, $invoices->allowedDifference(100));
    }

    public function test_quote_terms_and_receipt_copies(): void
    {
        $line = ['description' => 'Oil filter', 'qty' => 1, 'unit_price' => 10, 'discount_pct' => 0, 'vat_rate' => 15, 'vat_amount' => 1.5, 'line_total_excl' => 10, 'line_total_incl' => 11.5];
        $branch = Branch::factory()->create();
        $customer = Customer::create(['customer_number' => 'C1', 'type' => 'cash', 'name' => 'Test customer', 'credit_limit' => 0]);
        $make = function (string $type) use ($line, $branch, $customer) {
            $d = SalesDocument::create(['document_number' => "T-{$type}", 'document_type' => $type, 'status' => 'posted', 'customer_id' => $customer->id, 'branch_id' => $branch->id, 'document_date' => now()->toDateString(), 'total_incl' => 11.5]);
            $d->lines()->create($line);

            return $d;
        };
        $seen = [];
        $this->mock(DocumentPdfService::class)->shouldReceive('render', 'slip')->andReturnUsing(function (string $view, array $data) use (&$seen) {
            $seen[$view] = $data;

            return \Mockery::mock(\Barryvdh\DomPDF\PDF::class, ['stream' => response('pdf')]);
        });
        $this->settings->set('documents.quote_terms_text', 'Good for three days only.');
        $this->settings->set('documents.receipt_copies', 2);
        $this->actingAs($this->admin)->get(route('sales.quotes.print', $make('quotation')))->assertOk();
        $this->get(route('sales.invoices.receipt', $make('invoice')))->assertOk();
        $this->assertSame('Good for three days only.', $seen['print.sales-quote']['footerText']);
        $this->assertSame(2, $seen['print.sales-receipt']['copies']);
    }

    /** A shop with one part on the shelf. @return array{Branch,Part,Customer} */
    private function shop(): array
    {
        $this->seed([ChartOfAccountsSeeder::class, FinancialPeriodSeeder::class, NumberSequenceSeeder::class]);
        $branch = Branch::factory()->create();
        $part = Part::factory()->create();
        app(StockLedgerService::class)->post($part->id, $branch, 'OPENING_BALANCE', 100, 40, 'Test', 1);

        return [$branch, $part, Customer::create(['customer_number' => 'C1', 'type' => 'cash', 'name' => 'Anna', 'credit_limit' => 0])];
    }

    private function sell(Branch $branch, Part $part, Customer $customer, float $qty = 1): SalesDocument
    {
        return app(SalesPostingService::class)->postInvoice($customer, $branch->id, [['part_id' => $part->id, 'qty' => $qty, 'unit_price' => 100]], [['method' => 'cash', 'amount' => 115 * $qty]], $this->admin->id);
    }

    public function test_points_come_with_a_sale_and_go_with_a_return(): void
    {
        [$branch, $part, $anna] = $this->shop();
        $points = fn () => (int) LoyaltyEntry::where('customer_id', $anna->id)->sum('points');
        $this->settings->set('sales.loyalty_earn_rate', 0.5);
        $sale = $this->sell($branch, $part, $anna, 3); // 345
        $this->assertSame(172, $points());
        $this->sell($branch, $part, Customer::create(['customer_number' => 'W', 'type' => 'cash', 'name' => 'Cash', 'is_walk_in' => true, 'credit_limit' => 0]));
        $this->assertSame(172, (int) LoyaltyEntry::sum('points'));

        $back = fn (float $qty) => app(SalesPostingService::class)->postCreditNote($sale, [['line_id' => $sale->lines[0]->id, 'qty' => $qty, 'restock' => true]], 'refund_cash', 'Wrong part', $this->admin->id);
        $back(1);
        $this->assertSame(115, $points());
        $this->setSetting('feature.sales.loyalty', false);
        $this->sell($branch, $part, $anna);
        $this->assertSame(115, $points(), 'no points when the shop gives none');
        $back(2);
        $this->assertSame(0, $points());

        LoyaltyEntry::create(['customer_id' => $anna->id, 'points' => 50, 'reason' => 'Old card']);
        $this->setSetting('feature.sales.loyalty', true);
        $this->actingAs($this->admin)->post(route('customers.loyalty.use', $anna), ['points' => 51, 'for' => 'Wipers'])->assertSessionHasErrors('points');
        $this->post(route('customers.loyalty.use', $anna), ['points' => 20, 'for' => 'Wipers'])->assertSessionHasNoErrors();
        $this->assertSame(30, $points());
        $this->get(route('customers.loyalty.index'))->assertOk();
    }

    public function test_goods_that_come_back_too_late_need_a_yes(): void
    {
        [$branch, $part, $anna] = $this->shop();
        $sale = $this->sell($branch, $part, $anna, 2);
        SalesDocument::whereKey($sale->id)->update(['document_date' => today()->subDays(31)]);
        $clerk = User::factory()->create(['password_changed_at' => now()]);
        $role = Role::create(['name' => 'Clerk', 'description' => 'Counter']);
        $role->systemRoutes()->attach(SystemRoute::firstOrCreate(['name' => 'sales.credit-notes.store'], ['description' => 'Return'])->id);
        $clerk->roles()->attach($role->id);
        $return = fn (array $more = []) => $this->actingAs($clerk)->post(route('sales.credit-notes.store', $sale), $more + ['mode' => 'refund_cash', 'reason' => 'Wrong part', 'lines' => [['line_id' => $sale->lines[0]->id, 'qty' => 1]]]);

        $return()->assertSessionHasErrors('supervisor');
        $this->assertSame(0, SalesDocument::where('document_type', 'credit_note')->count());
        $return(['supervisor_username' => $this->admin->username, 'supervisor_password' => 'password'])->assertSessionHasNoErrors();
        $this->settings->set('sales.return_window_days', 60);
        $return()->assertSessionHasNoErrors();
        $this->assertSame(2, SalesDocument::where('document_type', 'credit_note')->count());
    }

    public function test_parts_that_do_not_move(): void
    {
        [$branch, $part] = $this->shop();
        StockLevel::query()->update(['last_movement_at' => now()->subDays(100)]);
        $this->assertSame(0, app(ReportService::class)->notMoving($branch->id)['count']);
        $this->settings->set('inventory.dead_stock_days', 90);
        $found = app(ReportService::class)->notMoving($branch->id);
        $this->assertSame([1, 4000.0, $part->part_number], [$found['count'], $found['value'], $found['rows'][0]['part_number']]);
        $this->actingAs($this->admin)->get(route('reports.inventory.index'))->assertOk();
    }

    public function test_running_low_is_told_once(): void
    {
        [$branch, $part] = $this->shop();
        NotificationRoute::create(['event_key' => 'inventory.stock_below_reorder', 'channel' => 'bell', 'recipient_type' => 'user', 'recipient_id' => $this->admin->id]);
        $told = function () {
            app(MoneyDayWork::class)->morning();

            return $this->admin->notifications()->count();
        };
        $this->assertSame(0, $told());
        StockLevel::query()->update(['reorder_point' => 100]);
        $this->assertSame(1, $told());
        $this->assertSame(1, $told(), 'not every morning');
        StockLevel::query()->update(['reorder_point' => 5]);
        $told();
        StockLevel::query()->update(['reorder_point' => 100]);
        $this->assertSame(2, $told());
    }

    public function test_every_shown_setting_is_read_by_the_code(): void
    {
        $code = '';
        foreach (['app', 'resources/views', 'config/business_rules.php', 'config/features.php', 'config/countries.php'] as $place) {
            foreach (is_dir(base_path($place)) ? File::allFiles(base_path($place)) : [base_path($place)] as $file) {
                $code .= file_get_contents((string) $file);
            }
        }
        $unread = collect(config('settings_registry'))->keys()->diff(config('settings_owners.without_effect'))
            ->reject(fn ($k) => str_contains($code, "'{$k}'") || str_contains($code, "\"{$k}\""))
            // Keys that are put together: feature.{switch}, money.reminder_{tone}
            ->reject(fn ($k) => str_starts_with($k, 'feature.') && isset(config('features')[substr($k, 8)]))
            ->reject(fn ($k) => str_starts_with($k, 'money.reminder_') && isset(ReminderService::TONES[substr($k, 15)]));
        $this->assertSame([], $unread->values()->all(), 'Connect the setting, or take it out.');
    }

    public function test_smallest_deposits(): void
    {
        [$branch, $part, $anna] = $this->shop();
        $this->settings->set('sales.layby_minimum_deposit_pct', 25);
        $layby = fn (float $deposit) => $this->actingAs($this->admin)->post(route('sales.laybys.store'), ['customer_id' => $anna->id, 'lines' => [['part_id' => $part->id, 'qty' => 2, 'unit_price' => 100 / 1.15]], 'payments' => [['method' => 'cash', 'amount' => $deposit]]]);
        $layby(49.99)->assertSessionHasErrors('payments');
        $layby(200.01)->assertSessionHasErrors('payments');
        $layby(50)->assertSessionHasNoErrors();
        $this->settings->set('sales.special_order_deposit_pct', 30);
        $this->assertSame(60.0, app(SpecialOrderService::class)->usualDeposit(200, $branch->id));
    }

    public function test_label_sizes(): void
    {
        [$branch] = $this->shop();
        $formats = fn () => collect(app(LabelService::class)->formats($branch));
        $before = json_encode($formats());
        foreach (['labels.a4_columns' => 4, 'labels.a4_rows' => 11, 'labels.a4_margin_mm' => 4, 'labels.thermal_width_mm' => 60, 'labels.thermal_height_mm' => 40] as $key => $value) {
            $this->settings->set($key, $value);
            $this->assertNotSame($before, $before = json_encode($formats()), $key);
        }
        $this->settings->set('labels.show_price', false);
        $this->settings->set('labels.default_format', 'thermal');
        $this->actingAs($this->admin)->get(route('inventory.labels.index'))->assertInertia(fn ($p) => $p->where('defaults.show_price', false)->where('defaults.format', 'thermal')->etc());
    }

    public function test_too_many_wrong_passwords_close_the_door_for_so_long(): void
    {
        $this->setSetting('security.max_failed_attempts', 3);
        $this->setSetting('security.lockout_minutes', 7);
        $try = fn (string $password) => $this->post(route('login'), ['login' => $this->admin->username, 'password' => $password]);
        foreach (range(1, 3) as $_) {
            $try('wrong');
        }
        $try('password');
        $this->assertGuest();
        $this->travel(8)->minutes();
        $try('password');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_an_order_that_waits_too_long_is_shown(): void
    {
        [$branch] = $this->shop();
        PurchaseOrder::create(['po_number' => 'PO1', 'supplier_id' => Supplier::create(['name' => 'S', 'supplier_number' => 'S1'])->id, 'branch_id' => $branch->id, 'status' => 'draft', 'order_date' => today()])
            ->forceFill(['created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5)])->saveQuietly();
        $status = fn () => collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->firstWhere('key', 'stale_draft_pos');
        $this->settings->set('purchasing.stale_draft_days', 10);
        $this->assertSame('ok', data_get($status(), 'status'));
        $this->settings->set('purchasing.stale_draft_days', 4);
        $this->assertSame('warn', data_get($status(), 'status'));
    }
}
