<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\SystemRoute;
use Illuminate\Database\Seeder;

/**
 * Sensible default route grants for every seeded role, so an administrator
 * starts from working templates and only adjusts. Patterns are matched with
 * fnmatch() against the registered route names (SystemRouteSeeder must run
 * first). Additive and idempotent: it never removes a grant an admin added.
 */
class RolePermissionSeeder extends Seeder
{
    /** Read-only access that every operational role gets to the catalogue + vehicle reference. */
    private const LOOKUP = [
        'inventory.parts.index', 'inventory.parts.show', 'inventory.stock.index',
        'vehicle-ref.fitment', 'vehicle-ref.cross-ref', 'vehicle-ref.makes.index',
        'vehicle-ref.models.index', 'vehicle-ref.models.show', 'vehicle-ref.engines.index',
        'vehicle-ref.bulletins.index', 'vehicle-ref.supersessions.index',
    ];

    /** Ask for parts to be bought, and follow your own requisitions. */
    private const ASK = ['purchasing.requisitions.index', 'purchasing.requisitions.show', 'purchasing.requisitions.print', 'purchasing.requisitions.create', 'purchasing.requisitions.store', 'purchasing.requisitions.edit', 'purchasing.requisitions.update', 'purchasing.requisitions.send', 'purchasing.requisitions.take-back', 'purchasing.requisitions.cancel', 'purchasing.requisitions.part-lookup'];

    public const DEFAULTS = [
        'Admin' => [
            'documents.send.*',
            'my-business.alerts.index', 'my-business.alerts.seen', 'my-business.alerts.seen-all', 'my-business.alerts.rules',
            'admin.*', 'auth.*', 'imports.*', 'system.*', 'reports.*',
            '*.index', '*.show', '*.print', '*.export', 'sales.pos.approve-discount', 'purchasing.requisitions.*',
            'inventory.labels.*', 'branch.all', 'company.all', 'approve.*', 'spend.anywhere', 'finance.today', 'see.cost', 'my-business.overview', 'my-business.approvals.*', 'my-business.rules', 'my-business.rules.*', 'my-business.setup', 'my-business.setup.*',
            'customers.create', 'customers.store', 'customers.edit', 'customers.update', 'customers.hold', 'customers.comms.store', 'customers.forget',
        ],
        'Manager' => [
            'documents.send.*',
            'my-business.alerts.index', 'my-business.alerts.seen', 'my-business.alerts.seen-all', 'my-business.alerts.rules',
            'branch.all', 'approve.*', 'spend.anywhere', 'see.cost', 'my-business.overview', 'my-business.approvals.*', 'my-business.rules', 'auth.users.*',
            'inventory.*', 'sales.*', 'purchasing.*', 'workshop.*', 'customers.*',
            'suppliers.*', 'finance.*', 'vehicle-ref.*', 'reports.*', 'imports.*',
            'admin.health', 'admin.health.*', 'admin.currencies.*', 'admin.settings.index', 'admin.settings.sales', 'admin.settings.purchasing', 'admin.settings.stock', 'admin.settings.money', 'admin.settings.workshop',
            'admin.sequences.index', 'admin.print.proof', 'admin.company.index', 'admin.business-profile.*', 'admin.backups.*',
            'admin.audit-log.*',
        ],
        'Cashier' => [
            'documents.send.*',
            ...self::ASK,
            'sales.pos', 'sales.pos.store', 'sales.pos.part-lookup', 'sales.pos.customer-lookup', 'sales.pos.verify-supervisor', 'sales.pos.offline.*', 'sales.invoices.*', 'sales.credit-notes.*', 'sales.quotes.*',
            'sales.kits.lookup', 'sales.kits.work-out', 'inventory.asked-for.store', 'sales.special-orders.*', 'sales.exchange-deposits.index', 'sales.exchange-deposits.give-back',
            'sales.orders.*', 'sales.online-orders.index', 'sales.online-orders.accept', 'sales.online-orders.decline', 'sales.laybys.*', 'sales.delivery-notes.*', 'sales.promotions.index',
            'sales.price-lists.index', 'sales.price-lists.show',
            'customers.index', 'customers.show', 'customers.create', 'customers.store',
            'customers.edit', 'customers.update', 'customers.statement', 'customers.statement.csv',
            'customers.comms.*', 'customers.loyalty.*',
            'finance.receipts.*', 'reports.cashup', 'reports.cashup.print', 'reports.fiscal-day.*',
            'finance.expenses.create', 'finance.expenses.store',
            'finance.shifts.index', 'finance.shifts.show', 'finance.shifts.open', 'finance.shifts.drop', 'finance.shifts.close',
        ],
        'Buyer' => [
            'documents.send.*',
            'see.cost',
            'purchasing.*', 'suppliers.*', 'inventory.reorder.*', 'inventory.asked-for.*', 'inventory.parts.*',
            'inventory.health.*', 'inventory.stock.index', 'inventory.stock.export', 'inventory.stock.reorder-levels',
            'inventory.categories.index', 'inventory.brands.index', 'inventory.serials.*',
            'reports.suppliers.*', 'reports.inventory.*', 'inventory.overview', 'inventory.movements.index', 'inventory.reconciliation.index', 'imports.*',
            'inventory.labels.*',
        ],
        'Accountant' => [
            'documents.send.*',
            'branch.all', 'see.cost', 'spend.anywhere',
            'finance.*', 'reports.*', 'customers.index', 'customers.show', 'customers.statement',
            'customers.statement.csv', 'customers.hold', 'customers.groups.index',
            'suppliers.index', 'suppliers.show', 'sales.invoices.index', 'sales.invoices.show',
            'sales.invoices.print', 'sales.credit-notes.index', 'sales.credit-notes.show',
            'sales.credit-notes.print', 'purchasing.invoices.*', 'purchasing.supplier-credits.index',
            'purchasing.orders.index', 'purchasing.orders.show', 'purchasing.grns.index',
            'admin.currencies.*', 'admin.sequences.index', 'admin.health', 'admin.audit-log.*',
        ],
        'Workshop' => [
            'documents.send.*',
            ...self::ASK,
            'workshop.*', 'customers.index', 'customers.show', 'customers.create', 'customers.store', 'sales.kits.*',
            'sales.invoices.index', 'sales.invoices.show', 'sales.invoices.print',
            'sales.invoices.receipt', 'reports.workshop.*', 'admin.settings.workshop',
            'finance.shifts.index', 'finance.shifts.show', 'finance.shifts.open', 'finance.shifts.drop', 'finance.shifts.close',
        ],
        'Inventory Clerk' => [
            'see.cost',
            ...self::ASK,
            'inventory.*', 'sales.kits.*', 'vehicle-ref.*', 'purchasing.grns.*', 'purchasing.orders.index',
            'purchasing.orders.show', 'purchasing.orders.print', 'purchasing.returns.*',
            'reports.inventory.*', 'suppliers.index', 'suppliers.show', 'imports.*',
            'workshop.parts.index', 'workshop.parts.issued', 'workshop.jobs.parts.return', 'workshop.parts.hand-over', 'workshop.jobs.parts.order', 'workshop.jobs.parts.ask-branch', 'workshop.jobs.show',
        ],
        // A manager of one or more branches: everything of the day, nothing of the whole business.
        'Branch manager' => [
            'documents.send.*',
            'my-business.alerts.index', 'my-business.alerts.seen', 'my-business.alerts.seen-all',
            'inventory.*', 'sales.*', 'purchasing.*', 'workshop.*', 'customers.*', 'suppliers.*', 'vehicle-ref.*',
            'finance.receipts.*', 'finance.payments.*', 'finance.today', 'finance.owed-to-us.*', 'finance.we-owe.*', 'finance.expenses.*', 'finance.repeating-bills.*',
            'finance.petty-cash.*', 'finance.shifts.*', 'finance.takings.*', 'spend.anywhere', 'reports.*', 'approve.*', 'see.cost', 'my-business.overview', 'my-business.approvals.*',
        ],
        'Mechanic' => [
            'workshop.dashboard', 'workshop.board', 'workshop.quality', 'workshop.history', 'workshop.schedule', 'workshop.inspections.*', 'workshop.findings.store', 'workshop.handover.store', 'workshop.jobs.index', 'workshop.jobs.show', 'workshop.jobs.update', 'workshop.jobs.transition', 'workshop.jobs.comeback', 'workshop.jobs.part-lookup',
            'workshop.jobs.labour.*', 'workshop.jobs.parts.*', 'workshop.jobs.kits.*', 'sales.kits.lookup', 'sales.kits.work-out', 'workshop.vehicles.index', 'workshop.vehicles.show',
            'workshop.estimates.part', 'workshop.advised.store', 'workshop.bookings.index', 'workshop.my-jobs.*', 'workshop.notes.*', 'workshop.checks.*', 'workshop.jobs.print',
        ],
        // Somebody outside who only looks: nothing here may save anything (AccountantExportTest).
        'Outside accountant' => [
            'branch.all', 'see.cost', 'finance.today', 'finance.accountant.index', 'finance.accountant.download.*', 'finance.receipts.index', 'finance.receipts.show', 'finance.payments.index', 'finance.payments.show',
            'finance.expenses.index', 'finance.expenses.show', 'finance.expenses.slip', 'finance.owed-to-us.index', 'finance.we-owe.index', 'finance.bank.index', 'finance.vat.index',
            'finance.invoices.index', 'finance.credit-notes.index', 'finance.reports.*', 'finance.gl.index', 'finance.coa.index', 'finance.journals.index', 'finance.journals.show', 'finance.periods.index',
            'sales.invoices.index', 'sales.invoices.show', 'sales.invoices.print', 'sales.credit-notes.index', 'sales.credit-notes.show', 'sales.credit-notes.print',
            'purchasing.invoices.index', 'purchasing.invoices.show', 'customers.index', 'customers.show', 'suppliers.index', 'suppliers.show',
        ],
        // One tablet on the wall for all mechanics: it opens only this screen.
        'Workshop tablet' => ['workshop.my-jobs.*'],
    ];

    public function run(): void
    {
        $names = SystemRoute::pluck('id', 'name');
        if ($names->isEmpty()) {
            $this->command?->warn('No system routes registered — run SystemRouteSeeder first.');

            return;
        }
        $this->grant($names);
    }

    /** Give each role its default share of these routes (route id by name). Never takes anything away. */
    public function grant($names): void
    {
        foreach (self::DEFAULTS as $roleName => $patterns) {
            $role = Role::where('name', $roleName)->first();
            if (! $role) {
                continue;
            }

            $patterns = $roleName === 'Admin' ? $patterns : array_merge($patterns, self::LOOKUP);
            $ids = self::expand($patterns, $names);
            $role->systemRoutes()->syncWithoutDetaching($ids);
            $this->command?->info(sprintf('%-16s %4d routes', $roleName, count($ids)));
        }
    }

    /** @return int[] */
    public static function expand(array $patterns, $names): array
    {
        $ids = [];
        foreach ($names as $name => $id) {
            foreach ($patterns as $pattern) {
                if ($name === $pattern || fnmatch($pattern, $name)) {
                    $ids[] = $id;
                    break;
                }
            }
        }

        return $ids;
    }
}
