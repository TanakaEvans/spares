<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BusinessProfileController;
use App\Http\Controllers\Admin\CommsController;
use App\Http\Controllers\Admin\CurrencyController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\NotificationsController;
use App\Http\Controllers\Admin\NumberSequenceController;
use App\Http\Controllers\Admin\PasswordPolicyController;
use App\Http\Controllers\Admin\PrintProofController;
use App\Http\Controllers\Admin\PrintTemplateController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoStepController;
use App\Http\Controllers\Auth\WelcomeController;
use App\Http\Controllers\Auth\WorkAccountController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Customers\CustomerGroupController;
use App\Http\Controllers\Customers\CustomerNoteController;
use App\Http\Controllers\Customers\LoyaltyController;
use App\Http\Controllers\DataImportController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DocumentSendController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\Finance\AccountantController;
use App\Http\Controllers\Finance\AssetController;
use App\Http\Controllers\Finance\BankController;
use App\Http\Controllers\Finance\BudgetController;
use App\Http\Controllers\Finance\CashController;
use App\Http\Controllers\Finance\ChartOfAccountsController;
use App\Http\Controllers\Finance\DocumentListController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\Finance\ExpenseKindController;
use App\Http\Controllers\Finance\GeneralLedgerController;
use App\Http\Controllers\Finance\JournalController;
use App\Http\Controllers\Finance\MoneyTodayController;
use App\Http\Controllers\Finance\OwedToUsController;
use App\Http\Controllers\Finance\PaymentController;
use App\Http\Controllers\Finance\PeriodController;
use App\Http\Controllers\Finance\ReceiptController;
use App\Http\Controllers\Finance\RepeatingBillController;
use App\Http\Controllers\Finance\ReportController;
use App\Http\Controllers\Finance\ShiftController;
use App\Http\Controllers\Finance\StandingEntryController;
use App\Http\Controllers\Finance\VatController;
use App\Http\Controllers\Finance\WeOweController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\HelpDocsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Inventory\AskedForController;
use App\Http\Controllers\Inventory\BinLocationController;
use App\Http\Controllers\Inventory\KitPackingController;
use App\Http\Controllers\Inventory\LabelController;
use App\Http\Controllers\Inventory\PartBrandController;
use App\Http\Controllers\Inventory\PartCategoryController;
use App\Http\Controllers\Inventory\PartController;
use App\Http\Controllers\Inventory\PartRelationController;
use App\Http\Controllers\Inventory\PhoneController;
use App\Http\Controllers\Inventory\SerialNumberController;
use App\Http\Controllers\Inventory\StockHealthController;
use App\Http\Controllers\Inventory\StockLevelController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Inventory\StockOverviewController;
use App\Http\Controllers\Inventory\StockTakeController;
use App\Http\Controllers\Inventory\TopUpController;
use App\Http\Controllers\LongWorkController;
use App\Http\Controllers\MyBusiness\AlertController;
use App\Http\Controllers\MyBusiness\ApprovalController;
use App\Http\Controllers\MyBusiness\CompaniesController;
use App\Http\Controllers\MyBusiness\ConnectionController;
use App\Http\Controllers\MyBusiness\FiscalController;
use App\Http\Controllers\MyBusiness\LicenceController;
use App\Http\Controllers\MyBusiness\MyDataController;
use App\Http\Controllers\MyBusiness\OverviewController;
use App\Http\Controllers\MyBusiness\RulesController;
use App\Http\Controllers\MyBusiness\SetupController;
use App\Http\Controllers\MyBusiness\TaxController;
use App\Http\Controllers\PaperController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\Purchasing\GrnController;
use App\Http\Controllers\Purchasing\GroupOrderController;
use App\Http\Controllers\Purchasing\ImportShipmentController;
use App\Http\Controllers\Purchasing\PriceComparisonController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\PurchaseOverviewController;
use App\Http\Controllers\Purchasing\PurchaseRequisitionController;
use App\Http\Controllers\Purchasing\SupplierCreditController;
use App\Http\Controllers\Purchasing\SupplierInvoiceController;
use App\Http\Controllers\Purchasing\SupplierReturnController;
use App\Http\Controllers\Reports\CashupController;
use App\Http\Controllers\Reports\CustomerReportController;
use App\Http\Controllers\Reports\DashboardController;
use App\Http\Controllers\Reports\FiscalDayController;
use App\Http\Controllers\Reports\FranchiseFeeController;
use App\Http\Controllers\Reports\GroupReportController;
use App\Http\Controllers\Reports\InventoryReportController;
use App\Http\Controllers\Reports\ReportListController;
use App\Http\Controllers\Reports\SalesReportController;
use App\Http\Controllers\Reports\ScheduledReportController;
use App\Http\Controllers\Reports\SupplierReportController;
use App\Http\Controllers\Reports\WorkshopReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\Sales\CreditNoteController;
use App\Http\Controllers\Sales\DeliveryNoteController;
use App\Http\Controllers\Sales\ExchangeDepositController;
use App\Http\Controllers\Sales\InvoiceController;
use App\Http\Controllers\Sales\KitController;
use App\Http\Controllers\Sales\LaybyController;
use App\Http\Controllers\Sales\OfflineTillController;
use App\Http\Controllers\Sales\OnlineOrderController;
use App\Http\Controllers\Sales\OrderController;
use App\Http\Controllers\Sales\PointOfSaleController;
use App\Http\Controllers\Sales\PriceListController;
use App\Http\Controllers\Sales\PriceRuleController;
use App\Http\Controllers\Sales\PromotionController;
use App\Http\Controllers\Sales\QuoteController;
use App\Http\Controllers\Sales\SpecialOrderController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\Suppliers\ApprovedSupplierController;
use App\Http\Controllers\Suppliers\SupplierContactController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Suppliers\SupplierPerformanceController;
use App\Http\Controllers\Suppliers\SupplierPriceListController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleRef\BulletinController;
use App\Http\Controllers\VehicleRef\CrossReferenceController;
use App\Http\Controllers\VehicleRef\EngineCodeController;
use App\Http\Controllers\VehicleRef\FitmentLookupController;
use App\Http\Controllers\VehicleRef\SupersessionController;
use App\Http\Controllers\VehicleRef\VehicleMakeController;
use App\Http\Controllers\VehicleRef\VehicleModelController;
use App\Http\Controllers\VerifyController;
use App\Http\Controllers\Workshop\BoardController;
use App\Http\Controllers\Workshop\BookingController;
use App\Http\Controllers\Workshop\EstimateController;
use App\Http\Controllers\Workshop\FollowUpController;
use App\Http\Controllers\Workshop\InspectionController;
use App\Http\Controllers\Workshop\JobCardController;
use App\Http\Controllers\Workshop\JobCheckController;
use App\Http\Controllers\Workshop\JobDepositController;
use App\Http\Controllers\Workshop\JobNoteController;
use App\Http\Controllers\Workshop\JobPartsController;
use App\Http\Controllers\Workshop\LabourCodeController;
use App\Http\Controllers\Workshop\MyJobsController;
use App\Http\Controllers\Workshop\OutsideWorkController;
use App\Http\Controllers\Workshop\PlanningController;
use App\Http\Controllers\Workshop\TechnicianController;
use App\Http\Controllers\Workshop\VehicleController;
use App\Http\Controllers\Workshop\WarrantyClaimController;
use App\Http\Controllers\Workshop\WorkshopOverviewController;
use App\Http\Controllers\Workshop\WorkshopQueueController;
use App\Http\Controllers\Workshop\WorkshopSetupController;
use App\Http\Middleware\EnsureHasRole;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\PortalAccess;
use App\Platform\Http\Controllers\Shop\HelpController;
use App\Platform\Http\Controllers\Shop\MyPlanController;
use App\Services\GlobalSearchService;
use App\Services\HomeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Redirect root to login
Route::get('/', function () {
    return redirect()->route('login');
})->name('welcome');

// Authentication Routes
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.submit');
Route::get('/login/work', [WorkAccountController::class, 'go'])->middleware('throttle:200,5')->name('login.work');
Route::get('/login/work/back', [WorkAccountController::class, 'back'])->middleware('throttle:200,5')->name('login.work.back');
Route::get('/login/code', [LoginController::class, 'code'])->name('login.code');
// A whole office comes from one address: here only against floods. Each person is locked after a few wrong codes.
Route::post('/login/code', [LoginController::class, 'checkCode'])->middleware('throttle:100,5')->name('login.code.check');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Public document verification (QR-code target — no login required)
// The page a till keeps for when the internet is down. It holds nothing about the business.
Route::view('/sell-offline', 'offline')->name('offline.app');

// The trade portal: people of a customer look up parts and order (docs/modules/02-sales-pos/2.15).
Route::prefix('portal')->name('portal.')->middleware(PortalAccess::class)->controller(PortalController::class)->group(function () {
    Route::get('login', 'login')->name('login');
    Route::post('login', 'enter')->middleware('throttle:10,1')->name('enter');
    Route::get('welcome/{token}', 'welcome')->middleware('throttle:30,1')->name('welcome');
    Route::post('welcome/{token}', 'choose')->middleware('throttle:10,1')->name('choose');
    Route::post('logout', 'logout')->name('logout');
    Route::get('/', 'parts')->name('parts');
    Route::get('find', 'find')->middleware('throttle:120,1')->name('find');
    Route::get('models/{make}', 'models')->name('models');
    Route::get('basket', 'basket')->name('basket');
    Route::post('prices', 'prices')->middleware('throttle:120,1')->name('prices');
    Route::post('total', 'total')->middleware('throttle:120,1')->name('total');
    Route::get('orders', 'orders')->name('orders');
    Route::post('orders', 'order')->middleware('throttle:20,1')->name('order');
    Route::get('orders/{order}', 'showOrder')->whereNumber('order')->name('orders.show');
    Route::post('orders/{order}/take-back', 'takeBack')->whereNumber('order')->name('orders.take-back');
    Route::get('account', 'account')->name('account');
    Route::get('papers/{kind}/{id}', 'paper')->whereNumber('id')->middleware('throttle:60,1')->name('paper');
});
Route::get('/verify/document', [VerifyController::class, 'show'])->name('verify.document');
// A paper we sent to a customer or supplier: the address is the key
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/paper/{token}', [PaperController::class, 'show'])->where('token', '[A-Za-z0-9]{32}')->name('papers.show');
    Route::get('/paper/{token}/pdf', [PaperController::class, 'pdf'])->where('token', '[A-Za-z0-9]{32}')->name('papers.pdf');
});

// The business's logo (the sign-in page shows it) and one-time links for a first password
Route::get('/brand/logo', [CompanyController::class, 'logo'])->name('brand.logo');
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/support/enter/{token}', [HelpController::class, 'enter'])->middleware('throttle:10,5')->name('support.enter');
    Route::get('/support/practice/{token}', [HelpController::class, 'enterPractice'])->name('support.practice');
    Route::get('/welcome/{token}', [WelcomeController::class, 'show'])->name('welcome.show');
    Route::post('/welcome/{token}', [WelcomeController::class, 'store'])->name('welcome.store');
});

// Protected Routes
Route::middleware(['auth', EnsurePasswordIsChanged::class, EnsureHasRole::class])->group(function () {
    // Home: the user's everyday tasks and what is waiting for them
    Route::get('/dashboard', [HomeController::class, 'dashboard'])->name('dashboard')->defaults('description', 'Open the Home page');
    Route::get('/dashboard/activity', [HomeController::class, 'activity'])->name('dashboard.activity')->defaults('description', 'What happened lately');
    Route::get('/dashboard/notifications', [HomeController::class, 'notifications'])->name('dashboard.notifications')->defaults('description', 'My messages');
    Route::get('/dashboard/actions', [HomeController::class, 'actions'])->name('dashboard.actions')->defaults('description', 'Work that waits for me');

    // A module has no page of its own: open its first screen this user may see.
    Route::get('/modules/{module}', function (Request $request, HomeService $home, string $module) {
        abort_unless(array_key_exists($module, config('navigation.modules') + config('navigation.moved')), 404);

        return redirect()->route($home->moduleRoute($request->user(), $module));
    })->name('modules.show')->defaults('description', 'Open a module');

    // Force Change Password Routes
    Route::get('password/change', [ChangePasswordController::class, 'show'])->name('password.change');
    Route::put('password/change', [ChangePasswordController::class, 'update'])->name('password.update');

    // My sign-in: a code from the phone after the password, for whoever wants it
    Route::get('my-sign-in', [TwoStepController::class, 'show'])->name('password.two-step');
    Route::middleware('throttle:10,5')->group(function () {
        Route::post('my-sign-in/start', [TwoStepController::class, 'start'])->name('password.two-step.start');
        Route::post('my-sign-in/confirm', [TwoStepController::class, 'confirm'])->name('password.two-step.confirm');
        Route::post('my-sign-in/codes', [TwoStepController::class, 'newCodes'])->name('password.two-step.codes');
        Route::post('my-sign-in/off', [TwoStepController::class, 'off'])->name('password.two-step.off');
        Route::post('my-sign-in/places/{place}/end', [TwoStepController::class, 'endPlace'])->name('password.places.end');
    });

    // People and what each role can do
    Route::prefix('auth')->name('auth.')->middleware('admin')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index')->defaults('description', 'See everybody who can sign in');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create')->defaults('description', 'Add a person');
        Route::post('users', [UserController::class, 'store'])->name('users.store')->defaults('description', 'Save a new person');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show')->defaults('description', 'See one person');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update')->defaults('description', 'Change a person');
        Route::post('users/{user}/let-in', [UserController::class, 'letInAgain'])->name('users.let-in')->defaults('description', 'Give a person a new way in');
        Route::post('users/{user}/sign-out', [UserController::class, 'signOut'])->name('users.sign-out')->defaults('description', 'Sign a person out everywhere');
        Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock')->defaults('description', 'Unlock a person');
        Route::post('users/{user}/two-step-off', [UserController::class, 'twoStepOff'])->name('users.two-step-off')->defaults('description', 'Let a person sign in without the phone code');
        Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status')->defaults('description', 'Switch a person on or off');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index')->defaults('description', 'See the roles');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store')->defaults('description', 'Copy a role');
        Route::get('roles/{role}', [RoleController::class, 'show'])->name('roles.show')->defaults('description', 'See what a role can do');
        Route::patch('roles/{role}', [RoleController::class, 'update'])->name('roles.update')->defaults('description', 'Change what a role can do');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy')->defaults('description', 'Remove a role');
    });
    Route::redirect('auth/management', '/auth/users'); // resetting a password is on the person's own page

    // Admin Routes (Company, Branches, Departments, Employees)
    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
        // Configuration Centre
        Route::get('settings', [SettingsController::class, 'index'])
            ->name('settings.index')
            ->defaults('description', 'Configuration centre — all system settings');
        foreach (array_keys(SettingsController::PARTS) as $part) {
            Route::get("settings/{$part}", [SettingsController::class, 'index'])->name("settings.{$part}")->defaults('part', $part)->defaults('description', "Settings of one module: {$part}");
        }
        Route::put('settings', [SettingsController::class, 'update'])
            ->name('settings.update')
            ->defaults('description', 'Save system settings');
        Route::delete('settings/override', [SettingsController::class, 'revert'])
            ->name('settings.revert')
            ->defaults('description', 'Revert a branch setting to the global value');

        // Currencies & Exchange Rates
        Route::get('currencies', [CurrencyController::class, 'index'])
            ->name('currencies.index')
            ->defaults('description', 'Manage currencies and exchange rates');
        Route::post('currencies/rates', [CurrencyController::class, 'storeRate'])
            ->name('currencies.rates.store')
            ->defaults('description', 'Capture a daily exchange rate');
        Route::patch('currencies/ways', [CurrencyController::class, 'toggleWay'])
            ->name('currencies.ways.toggle')
            ->defaults('description', 'Switch a way to pay on or off');
        Route::post('currencies/ways', [CurrencyController::class, 'addWay'])
            ->name('currencies.ways.store')
            ->defaults('description', 'Add a way to pay');
        Route::patch('currencies/ways/default', [CurrencyController::class, 'setDefaultWay'])
            ->name('currencies.ways.default')
            ->defaults('description', 'Pick the way the till opens on');
        Route::patch('currencies/ways/{payWay}/rename', [CurrencyController::class, 'renameWay'])
            ->name('currencies.ways.rename')
            ->defaults('description', 'Rename a way to pay');
        Route::patch('currencies/ways/{payWay}/move', [CurrencyController::class, 'moveWay'])
            ->name('currencies.ways.move')
            ->defaults('description', 'Reorder a way to pay');
        Route::patch('currencies/{currency}/toggle', [CurrencyController::class, 'toggleActive'])
            ->name('currencies.toggle')
            ->defaults('description', 'Activate or deactivate a currency');
        Route::patch('currencies/{currency}/base', [CurrencyController::class, 'setBase'])
            ->name('currencies.set-base')
            ->defaults('description', 'Make a currency the base currency (only before any journals exist)');

        // Document proof (print pipeline verification)
        Route::get('print/proof', PrintProofController::class)
            ->name('print.proof')
            ->defaults('description', 'Render the document pipeline proof PDF');

        // System Health & Integrity dashboard
        Route::get('health', [HealthController::class, 'index'])
            ->name('health')
            ->defaults('description', 'System health & integrity dashboard');
        Route::post('health/run', [HealthController::class, 'run'])
            ->name('health.run')->defaults('description', 'Run and record a full health check');
        Route::get('backups/{file}/download', [BackupController::class, 'download'])
            ->name('backups.download')->where('file', '[A-Za-z0-9._-]+')->defaults('description', 'Download a database backup');
        Route::get('audit-log', [AuditLogController::class, 'index'])
            ->name('audit-log.index')->defaults('description', 'Audit trail — who changed what, when, before/after');
        Route::post('health/post-opening-stock', [HealthController::class, 'postOpeningStock'])
            ->name('health.post-opening-stock')
            ->defaults('description', 'Post the opening inventory balance to the GL');

        // Password policy, comms, print templates, notifications, backups
        Route::get('what-we-do', [BusinessProfileController::class, 'index'])->name('business-profile.index')->defaults('description', 'What we do');
        Route::put('what-we-do', [BusinessProfileController::class, 'update'])->name('business-profile.update')->defaults('description', 'Change what we do');
        Route::get('password-policy', [PasswordPolicyController::class, 'index'])->name('password-policy.index')->defaults('description', 'Password policy');
        Route::put('password-policy', [PasswordPolicyController::class, 'update'])->name('password-policy.update')->defaults('description', 'Update password policy');
        Route::post('password-policy/would-go', [PasswordPolicyController::class, 'wouldGo'])->name('password-policy.would-go')->defaults('description', 'See how much would be cleared');
        Route::put('password-policy/work-account', [PasswordPolicyController::class, 'workAccount'])->name('password-policy.work-account')->defaults('description', 'Set up signing in with a work account');
        Route::delete('password-policy/work-account', [PasswordPolicyController::class, 'dropWorkAccount'])->name('password-policy.work-account.destroy')->defaults('description', 'Stop signing in with a work account');
        Route::get('comms', [CommsController::class, 'index'])->name('comms.index')->defaults('description', 'Email & SMS settings');
        Route::put('comms', [CommsController::class, 'update'])->name('comms.update')->defaults('description', 'Update comms settings');
        Route::get('print-templates', [PrintTemplateController::class, 'index'])->name('print-templates.index')->defaults('description', 'Print templates');
        Route::put('print-templates', [PrintTemplateController::class, 'update'])->name('print-templates.update')->defaults('description', 'Update print templates');
        Route::get('notifications-centre', [NotificationsController::class, 'index'])->name('notifications-centre.index')->defaults('description', 'Notifications centre');
        Route::get('backups', [BackupController::class, 'index'])->name('backups.index')->defaults('description', 'Backup management');
        Route::post('backups', [BackupController::class, 'store'])->name('backups.store')->defaults('description', 'Create a backup');

        // Number Sequences
        Route::get('sequences', [NumberSequenceController::class, 'index'])
            ->name('sequences.index')
            ->defaults('description', 'Configure document number sequences');
        Route::patch('sequences/{sequence}', [NumberSequenceController::class, 'update'])
            ->name('sequences.update')
            ->defaults('description', 'Update a document number sequence');

        // Sections
        Route::resource('sections', SectionController::class)->except(['create', 'show', 'edit']);

        // Company Details
        Route::get('company', [CompanyController::class, 'index'])
            ->name('company.index')
            ->defaults('description', 'View and manage company details');
        Route::post('company', [CompanyController::class, 'store'])
            ->name('company.store')
            ->defaults('description', 'Save company details');
        Route::post('company/logo', [CompanyController::class, 'uploadLogo'])
            ->name('company.logo')
            ->defaults('description', 'Upload company logo');

        // Companies of one owner
        Route::controller(CompaniesController::class)->prefix('companies')->name('companies.')->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'See the companies');
            Route::get('new', 'create')->name('create')->defaults('description', 'Form to add a company');
            Route::post('/', 'store')->name('store')->defaults('description', 'Add a company');
            Route::get('{company}', 'show')->name('show')->defaults('description', 'See one company');
            Route::patch('{company}', 'update')->name('update')->defaults('description', 'Change a company');
            Route::post('{company}/logo', 'logo')->name('logo')->defaults('description', 'Change the logo of a company');
        });

        // Branches CRUD
        Route::get('branches', [BranchController::class, 'index'])
            ->name('branches.index')
            ->defaults('description', 'View and manage company branches');
        Route::get('branches/create', [BranchController::class, 'create'])
            ->name('branches.create')
            ->defaults('description', 'Create new branch');
        Route::post('branches', [BranchController::class, 'store'])
            ->name('branches.store')
            ->defaults('description', 'Save new branch');
        Route::get('branches/{branch}', [BranchController::class, 'show'])
            ->name('branches.show')
            ->defaults('description', 'View branch details');
        Route::patch('branches/{branch}', [BranchController::class, 'update'])
            ->name('branches.update')
            ->defaults('description', 'Update branch information');
        Route::post('branches/{branch}/main', [BranchController::class, 'makeMain'])->name('branches.main')->defaults('description', 'Make this the main branch');
        Route::patch('branches/{branch}/toggle-status', [BranchController::class, 'toggleStatus'])
            ->name('branches.toggle-status')
            ->defaults('description', 'Activate or deactivate branch');

        // Departments CRUD
        Route::get('departments', [DepartmentController::class, 'index'])
            ->name('departments.index')
            ->defaults('description', 'View and manage departments');
        Route::get('departments/create', [DepartmentController::class, 'create'])
            ->name('departments.create')
            ->defaults('description', 'Create new department');
        Route::post('departments', [DepartmentController::class, 'store'])
            ->name('departments.store')
            ->defaults('description', 'Save new department');
        Route::get('departments/{department}', [DepartmentController::class, 'show'])
            ->name('departments.show')
            ->defaults('description', 'View department details');
        Route::get('departments/{department}/edit', [DepartmentController::class, 'edit'])
            ->name('departments.edit')
            ->defaults('description', 'Edit department information');
        Route::patch('departments/{department}', [DepartmentController::class, 'update'])
            ->name('departments.update')
            ->defaults('description', 'Update department information');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])
            ->name('departments.destroy')
            ->defaults('description', 'Delete department');
        Route::patch('departments/{department}/toggle-status', [DepartmentController::class, 'toggleStatus'])
            ->name('departments.toggle-status')
            ->defaults('description', 'Activate or deactivate department');

        // Employees CRUD
        Route::get('employees', [EmployeeController::class, 'index'])
            ->name('employees.index')
            ->defaults('description', 'View and manage employees');
        Route::get('employees/create', [EmployeeController::class, 'create'])
            ->name('employees.create')
            ->defaults('description', 'Add new employee');
        Route::post('employees', [EmployeeController::class, 'store'])
            ->name('employees.store')
            ->defaults('description', 'Save new employee');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])
            ->name('employees.show')
            ->defaults('description', 'View employee details');
        Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])
            ->name('employees.edit')
            ->defaults('description', 'Edit employee information');
        Route::patch('employees/{employee}', [EmployeeController::class, 'update'])
            ->name('employees.update')
            ->defaults('description', 'Update employee information');
        Route::patch('employees/{employee}/toggle-status', [EmployeeController::class, 'toggleStatus'])
            ->name('employees.toggle-status')
            ->defaults('description', 'Activate or deactivate employee');
        Route::get('employees/{employee}/create-user', [EmployeeController::class, 'createUserAccount'])
            ->name('employees.create-user')
            ->defaults('description', 'Create user account for employee');
    });

    // Legacy settings routes → the real Configuration Centre.
    Route::get('/settings', fn () => redirect()->route('admin.settings.index'))->name('settings.index');
    Route::get('/system/settings', fn () => redirect()->route('admin.settings.index'))
        ->name('system.settings')->defaults('description', 'System settings');

    // Activity log — audited trail of posted financial events.
    Route::get('/system/logs', [SystemController::class, 'logs'])
        ->name('system.logs')->defaults('description', 'Activity log');

    // ── Vehicle Reference module ─────────────────────────────────────────
    Route::prefix('vehicle-ref')->name('vehicle-ref.')->group(function () {
        Route::get('fitment', FitmentLookupController::class)
            ->name('fitment')->defaults('description', 'Find every part that fits a vehicle');
        Route::get('fitment/vehicles', [FitmentLookupController::class, 'vehicles'])
            ->name('fitment.vehicles')->defaults('description', 'Type-a-vehicle search for the fitment lookup');
        Route::get('cross-ref', CrossReferenceController::class)
            ->name('cross-ref')->defaults('description', 'Search any part number across all references');

        Route::get('makes', [VehicleMakeController::class, 'index'])->name('makes.index');
        Route::post('makes', [VehicleMakeController::class, 'store'])->name('makes.store');
        Route::get('makes/{make}', [VehicleMakeController::class, 'show'])->name('makes.show')->defaults('description', 'Vehicle make detail — models, engines, fitted parts');
        Route::patch('makes/{make}', [VehicleMakeController::class, 'update'])->name('makes.update');
        Route::delete('makes/{make}', [VehicleMakeController::class, 'destroy'])->name('makes.destroy')->defaults('description', 'Delete (or deactivate if in use) a vehicle make');

        Route::get('models', [VehicleModelController::class, 'index'])->name('models.index');
        Route::post('models', [VehicleModelController::class, 'store'])->name('models.store');
        Route::get('models/{model}', [VehicleModelController::class, 'show'])->name('models.show');
        Route::patch('models/{model}', [VehicleModelController::class, 'update'])->name('models.update')->defaults('description', 'Edit a vehicle model');
        Route::delete('models/{model}', [VehicleModelController::class, 'destroy'])->name('models.destroy')->defaults('description', 'Delete (or deactivate if in use) a vehicle model');
        Route::post('models/{model}/variants', [VehicleModelController::class, 'storeVariant'])->name('models.variants.store');
        Route::patch('models/{model}/variants/{variant}', [VehicleModelController::class, 'updateVariant'])->name('models.variants.update')->defaults('description', 'Edit a vehicle variant');
        Route::delete('models/{model}/variants/{variant}', [VehicleModelController::class, 'destroyVariant'])->name('models.variants.destroy')->defaults('description', 'Delete an unused vehicle variant');

        Route::get('engines', [EngineCodeController::class, 'index'])->name('engines.index');
        Route::post('engines', [EngineCodeController::class, 'store'])->name('engines.store');
        Route::get('engines/{engine}', [EngineCodeController::class, 'show'])->name('engines.show')->defaults('description', 'Engine code detail — vehicles and fitted parts');
        Route::patch('engines/{engine}', [EngineCodeController::class, 'update'])->name('engines.update')->defaults('description', 'Edit an engine code');
        Route::delete('engines/{engine}', [EngineCodeController::class, 'destroy'])->name('engines.destroy')->defaults('description', 'Delete an unused engine code');

        Route::get('supersessions', [SupersessionController::class, 'index'])->name('supersessions.index')->defaults('description', 'Part supersessions');
        Route::get('bulletins', [BulletinController::class, 'index'])->name('bulletins.index')->defaults('description', 'Technical bulletins');
        Route::post('bulletins', [BulletinController::class, 'store'])->name('bulletins.store')->defaults('description', 'Publish a bulletin');
    });

    // ── Inventory module ─────────────────────────────────────────────────
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('parts', [PartController::class, 'index'])->name('parts.index');
        Route::get('parts/export', [PartController::class, 'export'])->name('parts.export')->defaults('description', 'Export parts to CSV');
        Route::get('parts/create', [PartController::class, 'create'])->name('parts.create');
        Route::post('parts', [PartController::class, 'store'])->name('parts.store');
        Route::get('parts/{part}', [PartController::class, 'show'])->name('parts.show');
        Route::get('parts/{part}/edit', [PartController::class, 'edit'])->name('parts.edit');
        Route::patch('parts/{part}', [PartController::class, 'update'])->name('parts.update');
        Route::delete('parts/{part}', [PartController::class, 'destroy'])->name('parts.destroy')->defaults('description', 'Delete (or retire) a part');

        Route::post('parts/{part}/cross-references', [PartRelationController::class, 'storeCrossReference'])->name('parts.crossrefs.store');
        Route::delete('parts/{part}/cross-references/{crossReference}', [PartRelationController::class, 'destroyCrossReference'])->name('parts.crossrefs.destroy');
        Route::post('parts/{part}/fitments', [PartRelationController::class, 'storeFitment'])->name('parts.fitments.store');
        Route::delete('parts/{part}/fitments/{fitment}', [PartRelationController::class, 'destroyFitment'])->name('parts.fitments.destroy');
        Route::post('parts/{part}/supersession', [PartRelationController::class, 'storeSupersession'])->name('parts.supersession.store');

        Route::get('categories', [PartCategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [PartCategoryController::class, 'store'])->name('categories.store');
        Route::patch('categories/{category}', [PartCategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [PartCategoryController::class, 'destroy'])->name('categories.destroy')->defaults('description', 'Delete (or deactivate if in use) a category');

        Route::get('brands', [PartBrandController::class, 'index'])->name('brands.index');
        Route::post('brands', [PartBrandController::class, 'store'])->name('brands.store');
        Route::get('brands/{brand}', [PartBrandController::class, 'show'])->name('brands.show')->defaults('description', 'Brand detail — its parts and stock');
        Route::patch('brands/{brand}', [PartBrandController::class, 'update'])->name('brands.update');
        Route::delete('brands/{brand}', [PartBrandController::class, 'destroy'])->name('brands.destroy')->defaults('description', 'Delete (or deactivate if in use) a brand');

        Route::get('bins', [BinLocationController::class, 'index'])->name('bins.index');
        Route::get('bins/{bin}', [BinLocationController::class, 'show'])->name('bins.show')->defaults('description', 'Bin location detail — parts stored here');
        Route::post('bins', [BinLocationController::class, 'store'])->name('bins.store');
        Route::patch('bins/{bin}', [BinLocationController::class, 'update'])->name('bins.update');
        Route::delete('bins/{bin}', [BinLocationController::class, 'destroy'])->name('bins.destroy');

        Route::get('labels', [LabelController::class, 'index'])->name('labels.index')->defaults('description', 'Print barcode labels');
        Route::get('labels/lookup', [LabelController::class, 'lookup'])->name('labels.lookup')->defaults('description', 'Find parts to label');
        Route::get('labels/print', [LabelController::class, 'print'])->name('labels.print')->defaults('description', 'Barcode labels PDF');
        Route::get('stock', [StockLevelController::class, 'index'])->name('stock.index');
        Route::get('stock/export', [StockLevelController::class, 'export'])->name('stock.export')->defaults('description', 'Export stock on hand to CSV');
        Route::patch('stock/{level}/reorder-levels', [StockMovementController::class, 'updateReorderLevels'])->name('stock.reorder-levels');

        Route::get('health', [StockHealthController::class, 'index'])->name('health.index')->defaults('description', 'Stock health');
        Route::get('health/export', [StockHealthController::class, 'export'])->name('health.export')->defaults('description', 'Download stock health');
        Route::post('health/refresh', [StockHealthController::class, 'refresh'])->name('health.refresh')->defaults('description', 'Work out stock health again');

        Route::get('overview', [StockOverviewController::class, 'dashboard'])->name('overview')->defaults('description', 'Stock in one view');
        Route::get('reconciliation', [\App\Http\Controllers\Inventory\StockReconciliationController::class, 'index'])->name('reconciliation.index')->defaults('description', 'Check stock against the documents');
        Route::get('movements', [StockOverviewController::class, 'movements'])->name('movements.index')->defaults('description', 'Everything that went in or out of stock');
        Route::get('adjustments', [StockMovementController::class, 'adjustments'])->name('adjustments.index');
        Route::get('adjustments/export', [StockMovementController::class, 'exportAdjustments'])->name('adjustments.export')->defaults('description', 'Export stock adjustments');
        Route::get('adjustments/{adjustment}', [StockMovementController::class, 'showAdjustment'])->name('adjustments.show')->defaults('description', 'Stock adjustment detail');
        Route::post('adjustments', [StockMovementController::class, 'storeAdjustment'])->name('adjustments.store');

        Route::get('transfers', [StockMovementController::class, 'transfers'])->name('transfers.index');
        Route::get('transfers/export', [StockMovementController::class, 'exportTransfers'])->name('transfers.export')->defaults('description', 'Export stock transfers');
        Route::get('transfers/{transfer}', [StockMovementController::class, 'showTransfer'])->name('transfers.show')->defaults('description', 'Stock transfer detail');
        Route::post('transfers', [StockMovementController::class, 'storeTransfer'])->name('transfers.store');
        Route::post('transfers/{transfer}/dispatch', [StockMovementController::class, 'dispatchTransfer'])->name('transfers.dispatch');
        Route::post('transfers/{transfer}/receive', [StockMovementController::class, 'receiveTransfer'])->name('transfers.receive');

        // Top up the branches from the store
        Route::controller(TopUpController::class)->prefix('top-up')->name('top-up.')->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'See what the branches need from the store');
            Route::post('/', 'store')->name('store')->defaults('description', 'Make a delivery to the branches');
            Route::get('{run}', 'show')->name('show')->defaults('description', 'See a delivery to the branches');
            Route::get('{run}/print', 'print')->name('print')->defaults('description', 'Print the pick list of a delivery');
            Route::patch('{run}/lines/{line}', 'change')->name('change')->defaults('description', 'Change how many go in a delivery');
            Route::post('{run}/leave', 'leave')->name('leave')->defaults('description', 'Say that a delivery has left');
            Route::post('{run}/cancel', 'cancel')->name('cancel')->defaults('description', 'Cancel a delivery');
        });

        Route::get('reorder', [StockMovementController::class, 'reorder'])->name('reorder.index');
        Route::post('reorder/create-pos', [StockMovementController::class, 'createReorderPos'])->name('reorder.create-pos');
        Route::post('reorder/preferred-supplier', [StockMovementController::class, 'setPreferredSupplier'])->name('reorder.preferred-supplier');

        Route::prefix('asked-for')->name('asked-for.')->controller(AskedForController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'What customers asked for');
            Route::post('/', 'store')->name('store')->defaults('description', 'Write down what we could not sell');
            Route::post('{part}/stock', 'stock')->name('stock')->defaults('description', 'Start stocking a part customers ask for');
        });
        Route::get('kit-packing', [KitPackingController::class, 'index'])->name('kit-packing.index')->defaults('description', 'Pack kits into boxes');
        Route::post('kit-packing/{kit}', [KitPackingController::class, 'store'])->name('kit-packing.store')->defaults('description', 'Pack or open kit boxes');

        Route::prefix('phone')->name('phone.')->controller(PhoneController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Count and receive with a phone');
            Route::post('remember', 'remember')->name('remember')->defaults('description', 'Remember the code on a box');
            Route::get('count/{stockTake}', 'count')->name('count')->defaults('description', 'Count with a phone');
            Route::get('count/{stockTake}/left', 'left')->name('left')->defaults('description', 'What is still to be counted');
            Route::get('count/{stockTake}/find', 'find')->name('find')->defaults('description', 'Find a scanned part');
            Route::post('count/{stockTake}', 'save')->name('save')->defaults('description', 'Save what was counted');
            Route::delete('count/{stockTake}/counts/{count}', 'takeBack')->name('take-back')->defaults('description', 'Take back an own count');
        });
        Route::get('stock-takes', [StockTakeController::class, 'index'])->name('stock-takes.index')->defaults('description', 'Stock takes — full and spot counts');
        Route::get('stock-takes/export', [StockTakeController::class, 'export'])->name('stock-takes.export')->defaults('description', 'Export stock takes');
        Route::get('stock-takes/create', [StockTakeController::class, 'create'])->name('stock-takes.create')->defaults('description', 'Start a new stock take');
        Route::post('stock-takes', [StockTakeController::class, 'store'])->name('stock-takes.store')->defaults('description', 'Snapshot stock and begin counting');
        Route::get('stock-takes/{stockTake}', [StockTakeController::class, 'show'])->name('stock-takes.show')->defaults('description', 'Count and review a stock take');
        Route::patch('stock-takes/{stockTake}/lines/{line}', [StockTakeController::class, 'recordCount'])->name('stock-takes.count')->defaults('description', 'Record a counted quantity');
        Route::post('stock-takes/{stockTake}/review', [StockTakeController::class, 'review'])->name('stock-takes.review')->defaults('description', 'Lock counts for review');
        Route::post('stock-takes/{stockTake}/post', [StockTakeController::class, 'post'])->name('stock-takes.post')->defaults('description', 'Post the variance as an adjustment');

        Route::get('serials', [SerialNumberController::class, 'index'])->name('serials.index')->defaults('description', 'Serial & batch tracking');
        Route::get('serials/part-lookup', [SerialNumberController::class, 'partLookup'])->name('serials.part-lookup')->defaults('description', 'Part lookup for serials');
        Route::post('serials', [SerialNumberController::class, 'store'])->name('serials.store')->defaults('description', 'Record a serial number');
    });

    // ── Send a paper by WhatsApp or email ────────────────────────────────
    Route::get('send/{kind}/{id}', [DocumentSendController::class, 'prepare'])->whereNumber('id')->name('documents.send.prepare')->defaults('description', 'Open the window to send a document');
    Route::post('send/{kind}/{id}', [DocumentSendController::class, 'store'])->whereNumber('id')->middleware('throttle:60,1')->name('documents.send.store')->defaults('description', 'Send a document by WhatsApp or email');
    Route::delete('sent/{send}', [DocumentSendController::class, 'stop'])->name('documents.send.stop')->defaults('description', 'Stop the link of a document that was sent');

    // ── Suppliers module ─────────────────────────────────────────────────
    Route::prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::get('export', [SupplierController::class, 'export'])->name('export')->defaults('description', 'Export suppliers to CSV');
        Route::get('create', [SupplierController::class, 'create'])->name('create');
        Route::post('/', [SupplierController::class, 'store'])->name('store');
        Route::get('price-files', [SupplierPriceListController::class, 'index'])->name('pricelists.index')->defaults('description', 'Price files of suppliers');
        Route::get('{supplier}', [SupplierController::class, 'show'])->name('show');
        Route::get('{supplier}/edit', [SupplierController::class, 'edit'])->name('edit');
        Route::patch('{supplier}', [SupplierController::class, 'update'])->name('update');
        Route::post('{supplier}/contacts', [SupplierController::class, 'storeContact'])->name('contacts.store');

        Route::get('{supplier}/price-lists/template', [SupplierPriceListController::class, 'template'])->name('pricelists.template');
        Route::get('{supplier}/price-lists/import', [SupplierPriceListController::class, 'import'])->name('pricelists.import');
        Route::post('{supplier}/price-lists/preview', [SupplierPriceListController::class, 'preview'])->name('pricelists.preview');
        Route::post('{supplier}/price-lists', [SupplierPriceListController::class, 'store'])->name('pricelists.store');
        Route::get('{supplier}/price-lists/{priceList}/changes', [SupplierPriceListController::class, 'changes'])->name('pricelists.changes')->defaults('description', 'See what changed in a price file');
        Route::put('{supplier}/price-lists/{priceList}/selling', [SupplierPriceListController::class, 'selling'])->name('pricelists.selling')->defaults('description', 'Change selling prices after new costs');
        Route::delete('{supplier}/price-lists/{priceList}', [SupplierPriceListController::class, 'destroy'])->name('pricelists.destroy')->defaults('description', 'Throw a price file away');
        Route::post('{supplier}/price-lists/{priceList}/activate', [SupplierPriceListController::class, 'activate'])->name('pricelists.activate');

        Route::get('lists/approved', [ApprovedSupplierController::class, 'index'])->name('approved.index')->defaults('description', 'Approved supplier list');
        Route::get('lists/contacts', [SupplierContactController::class, 'index'])->name('contacts.index')->defaults('description', 'All supplier contacts');
        Route::get('lists/performance', [SupplierPerformanceController::class, 'index'])->name('performance.index')->defaults('description', 'Supplier performance');
    });

    // ── Purchasing module ────────────────────────────────────────────────
    Route::prefix('purchasing')->name('purchasing.')->group(function () {
        Route::get('/', [PurchaseOverviewController::class, 'dashboard'])->name('overview')->defaults('description', 'Buying in one view');
        Route::get('requisitions', [PurchaseRequisitionController::class, 'index'])->name('requisitions.index')->defaults('description', 'What somebody asked for');
        Route::get('requisitions/create', [PurchaseRequisitionController::class, 'create'])->name('requisitions.create')->defaults('description', 'Ask for parts to be bought');
        Route::get('requisitions/part-lookup', [PurchaseRequisitionController::class, 'partLookup'])->name('requisitions.part-lookup')->defaults('description', 'Find a part to ask for');
        Route::post('requisitions', [PurchaseRequisitionController::class, 'store'])->name('requisitions.store')->defaults('description', 'Save a requisition');
        Route::get('requisitions/{requisition}', [PurchaseRequisitionController::class, 'show'])->name('requisitions.show')->defaults('description', 'One requisition');
        Route::get('requisitions/{requisition}/edit', [PurchaseRequisitionController::class, 'edit'])->name('requisitions.edit')->defaults('description', 'Change a requisition');
        Route::put('requisitions/{requisition}', [PurchaseRequisitionController::class, 'update'])->name('requisitions.update')->defaults('description', 'Save a changed requisition');
        Route::post('requisitions/{requisition}/send', [PurchaseRequisitionController::class, 'send'])->name('requisitions.send')->defaults('description', 'Send a requisition for approval');
        Route::post('requisitions/{requisition}/take-back', [PurchaseRequisitionController::class, 'takeBack'])->name('requisitions.take-back')->defaults('description', 'Take a requisition back');
        Route::post('requisitions/{requisition}/cancel', [PurchaseRequisitionController::class, 'cancel'])->name('requisitions.cancel')->defaults('description', 'Cancel a requisition');
        Route::get('requisitions/{requisition}/print', [PurchaseRequisitionController::class, 'print'])->name('requisitions.print')->defaults('description', 'Print a requisition');
        Route::get('history', [PurchaseOverviewController::class, 'history'])->name('history.index')->defaults('description', 'Everything that was bought');
        Route::get('for-all-branches', [GroupOrderController::class, 'index'])->name('group-orders.index')->defaults('description', 'What to buy for all branches');
        Route::post('for-all-branches', [GroupOrderController::class, 'store'])->name('group-orders.store')->defaults('description', 'Order for all branches');
        Route::get('orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/export', [PurchaseOrderController::class, 'export'])->name('orders.export')->defaults('description', 'Export purchase orders');
        Route::get('orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
        Route::get('orders/part-lookup', [PurchaseOrderController::class, 'partLookup'])->name('orders.part-lookup');
        Route::post('orders', [PurchaseOrderController::class, 'store'])->name('orders.store');
        Route::get('orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/transition', [PurchaseOrderController::class, 'transition'])->name('orders.transition');
        Route::get('orders/{order}/print', [PurchaseOrderController::class, 'print'])->name('orders.print');

        Route::get('grns', [GrnController::class, 'index'])->name('grns.index');
        Route::get('grns/export', [GrnController::class, 'export'])->name('grns.export')->defaults('description', 'Export goods received notes');
        Route::get('grns/{grn}', [GrnController::class, 'show'])->name('grns.show')->defaults('description', 'Goods received note detail');
        Route::get('orders/{order}/receive', [GrnController::class, 'create'])->name('grns.create');
        Route::post('orders/{order}/receive', [GrnController::class, 'store'])->name('grns.store');
        Route::get('orders/{order}/phone', [PhoneController::class, 'receive'])->name('grns.phone')->defaults('description', 'Receive goods with a phone');

        Route::get('invoices', [SupplierInvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/export', [SupplierInvoiceController::class, 'export'])->name('invoices.export')->defaults('description', 'Export supplier invoices');
        Route::get('invoices/{supplierInvoice}', [SupplierInvoiceController::class, 'show'])->name('invoices.show')->defaults('description', 'Supplier invoice detail');
        Route::get('grns/{grn}/invoice', [SupplierInvoiceController::class, 'create'])->name('invoices.create');
        Route::post('grns/{grn}/invoice', [SupplierInvoiceController::class, 'store'])->name('invoices.store');
        Route::post('invoices/{invoice}/post', [SupplierInvoiceController::class, 'post'])->name('invoices.post');

        Route::get('returns', [SupplierReturnController::class, 'index'])->name('returns.index');
        Route::get('returns/export', [SupplierReturnController::class, 'export'])->name('returns.export')->defaults('description', 'Export supplier returns');
        Route::get('returns/create', [SupplierReturnController::class, 'create'])->name('returns.create');
        Route::get('returns/{supplierReturn}', [SupplierReturnController::class, 'show'])->name('returns.show')->defaults('description', 'Supplier return detail');
        Route::post('returns', [SupplierReturnController::class, 'store'])->name('returns.store');
        Route::post('returns/{return}/ship', [SupplierReturnController::class, 'ship'])->name('returns.ship');
        Route::post('returns/{return}/credit', [SupplierReturnController::class, 'credit'])->name('returns.credit');

        Route::get('supplier-credits', [SupplierCreditController::class, 'index'])->name('supplier-credits.index')->defaults('description', 'Supplier credit notes');
        Route::get('supplier-credits/export', [SupplierCreditController::class, 'export'])->name('supplier-credits.export')->defaults('description', 'Export supplier credits');

        Route::get('imports', [ImportShipmentController::class, 'index'])->name('imports.index')->defaults('description', 'Import shipments');
        Route::get('imports/{shipment}', [ImportShipmentController::class, 'show'])->name('imports.show')->defaults('description', 'Import shipment detail');
        Route::post('imports', [ImportShipmentController::class, 'store'])->name('imports.store')->defaults('description', 'Create an import shipment');
        Route::post('imports/{shipment}/transition', [ImportShipmentController::class, 'transition'])->name('imports.transition')->defaults('description', 'Update shipment status');
        Route::get('price-comparison', [PriceComparisonController::class, 'index'])->name('price-comparison.index')->defaults('description', 'Supplier price comparison');
    });

    // ── Customers module ─────────────────────────────────────────────────
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::post('{customer}/forget', [CustomerController::class, 'forget'])->name('forget')->defaults('description', 'Remove a person\'s details');
        Route::get('/', [CustomerController::class, 'index'])->name('index')->defaults('description', 'Customer directory');
        Route::get('export', [CustomerController::class, 'export'])->name('export')->defaults('description', 'Export customers to CSV');
        Route::get('groups', [CustomerGroupController::class, 'index'])->name('groups.index')->defaults('description', 'Customer groups and their price lists');
        Route::post('groups', [CustomerGroupController::class, 'store'])->name('groups.store')->defaults('description', 'Create a customer group');
        Route::patch('groups/{group}', [CustomerGroupController::class, 'update'])->name('groups.update')->defaults('description', 'Update a customer group');
        Route::get('create', [CustomerController::class, 'create'])->name('create')->defaults('description', 'Add a customer');
        Route::post('/', [CustomerController::class, 'store'])->name('store')->defaults('description', 'Save a new customer');
        Route::get('{customer}', [CustomerController::class, 'show'])->name('show')->defaults('description', 'Customer detail and account');
        Route::get('{customer}/statement', [CustomerController::class, 'statement'])->name('statement')->defaults('description', 'Print a customer account statement');
        Route::get('{customer}/statement.csv', [CustomerController::class, 'statementCsv'])->name('statement.csv')->defaults('description', 'Export a customer statement to CSV');
        Route::get('{customer}/edit', [CustomerController::class, 'edit'])->name('edit')->defaults('description', 'Edit a customer');
        Route::patch('{customer}', [CustomerController::class, 'update'])->name('update')->defaults('description', 'Update a customer');
        Route::post('{customer}/hold', [CustomerController::class, 'toggleHold'])->name('hold')->defaults('description', 'Place or release a credit hold');

        Route::get('comms/log', [CustomerNoteController::class, 'index'])->name('comms.index')->defaults('description', 'Communication log');
        Route::get('comms/customer-lookup', [CustomerNoteController::class, 'customerLookup'])->name('comms.customer-lookup')->defaults('description', 'Find the customer of a note');
        Route::post('comms/log', [CustomerNoteController::class, 'store'])->name('comms.store')->defaults('description', 'Log a communication');
        Route::get('loyalty/programme', [LoyaltyController::class, 'index'])->name('loyalty.index')->defaults('description', 'Loyalty programme');
        Route::post('{customer}/loyalty', [LoyaltyController::class, 'use'])->name('loyalty.use')->defaults('description', 'Take off points a customer uses');
    });

    // ── Sales & POS module ───────────────────────────────────────────────
    Route::prefix('sales')->name('sales.')->group(function () {
        // Point of sale
        Route::get('pos', [PointOfSaleController::class, 'create'])->name('pos')->defaults('description', 'Counter sales till');
        Route::get('pos/part-lookup', [PointOfSaleController::class, 'partLookup'])->name('pos.part-lookup')->defaults('description', 'Till part search');
        Route::get('pos/customer-lookup', [PointOfSaleController::class, 'customerLookup'])->name('pos.customer-lookup')->defaults('description', 'Till customer search');
        Route::post('pos', [PointOfSaleController::class, 'store'])->name('pos.store')->defaults('description', 'Post a counter sale');
        Route::post('pos/verify-supervisor', [PointOfSaleController::class, 'approveDiscount'])->name('pos.verify-supervisor')->defaults('description', 'Till asks a supervisor to approve an over-limit discount');
        Route::post('pos/approve-discount', [PointOfSaleController::class, 'approveDiscount'])->name('pos.approve-discount')->defaults('description', 'Authority to approve over-limit till discounts (supervisor)');

        // Selling without internet
        Route::get('pos/offline/data', [OfflineTillController::class, 'data'])->name('pos.offline.data')->defaults('description', 'Till keeps a copy of the prices');
        Route::post('pos/offline/send', [OfflineTillController::class, 'send'])->name('pos.offline.send')->defaults('description', 'Till sends sales made without internet');
        Route::prefix('offline')->name('offline.')->controller(OfflineTillController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Tills that sell without internet');
            Route::post('/', 'register')->name('register')->defaults('description', 'Let a PC sell without internet');
            Route::post('{till}/stop', 'stop')->name('stop')->defaults('description', 'Stop a till that sells without internet');
            Route::post('sales/{sale}/retry', 'retry')->name('retry')->defaults('description', 'Save an offline sale again');
            Route::post('sales/{sale}/checked', 'checked')->name('checked')->defaults('description', 'Mark an offline sale as looked at');
        });

        // Invoices
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index')->defaults('description', 'Tax invoices');
        Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export')->defaults('description', 'Export tax invoices');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show')->defaults('description', 'Invoice detail');
        Route::post('invoices/{invoice}/car', [InvoiceController::class, 'forCar'])->name('invoices.car')->defaults('description', 'Say which car the parts of an invoice were for');
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print')->defaults('description', 'Print an A4 tax invoice');
        Route::get('invoices/{invoice}/receipt', [InvoiceController::class, 'receipt'])->name('invoices.receipt')->defaults('description', 'Print an 80mm receipt');

        // Credit notes
        Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index')->defaults('description', 'Credit notes and returns');
        Route::get('credit-notes/export', [CreditNoteController::class, 'export'])->name('credit-notes.export')->defaults('description', 'Export credit notes');
        Route::get('invoices/{invoice}/credit', [CreditNoteController::class, 'create'])->name('credit-notes.create')->defaults('description', 'Raise a credit note');
        Route::post('invoices/{invoice}/credit', [CreditNoteController::class, 'store'])->name('credit-notes.store')->defaults('description', 'Post a credit note');
        Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show')->defaults('description', 'Credit note detail');
        Route::get('credit-notes/{creditNote}/print', [CreditNoteController::class, 'print'])->name('credit-notes.print')->defaults('description', 'Print a credit note');

        // Quotations
        Route::get('quotes', [QuoteController::class, 'index'])->name('quotes.index')->defaults('description', 'Quotations');
        Route::get('quotes/export', [QuoteController::class, 'export'])->name('quotes.export')->defaults('description', 'Export quotations');
        Route::get('quotes/create', [QuoteController::class, 'create'])->name('quotes.create')->defaults('description', 'New quotation');
        Route::post('quotes', [QuoteController::class, 'store'])->name('quotes.store')->defaults('description', 'Save a quotation');
        Route::get('quotes/{quote}', [QuoteController::class, 'show'])->name('quotes.show')->defaults('description', 'Quotation detail');
        Route::post('quotes/{quote}/convert', [QuoteController::class, 'convert'])->name('quotes.convert')->defaults('description', 'Convert a quote to an order');
        Route::get('quotes/{quote}/print', [QuoteController::class, 'print'])->name('quotes.print')->defaults('description', 'Print a quotation');

        // Sales orders
        Route::prefix('online-orders')->name('online-orders.')->controller(OnlineOrderController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Orders customers placed online');
            Route::post('people', 'invite')->name('people.store')->defaults('description', 'Let a customer order online');
            Route::post('people/{person}/link', 'link')->name('people.link')->defaults('description', 'New login link for a customer');
            Route::post('people/{person}/off', 'off')->name('people.off')->defaults('description', 'Stop online access of a customer');
            Route::post('{order}/accept', 'accept')->name('accept')->defaults('description', 'Accept an online order');
            Route::post('{order}/decline', 'decline')->name('decline')->defaults('description', 'Say no to an online order');
        });
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index')->defaults('description', 'Sales orders');
        Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export')->defaults('description', 'Export sales orders');
        Route::get('orders/create', [OrderController::class, 'create'])->name('orders.create')->defaults('description', 'New sales order');
        Route::post('orders', [OrderController::class, 'store'])->name('orders.store')->defaults('description', 'Save a sales order');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show')->defaults('description', 'Sales order detail');
        Route::post('orders/{order}/fulfil', [OrderController::class, 'fulfil'])->name('orders.fulfil')->defaults('description', 'Fulfil an order and invoice it');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel')->defaults('description', 'Cancel an order');

        // Service kits
        Route::prefix('kits')->name('kits.')->controller(KitController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Service kits');
            Route::get('create', 'create')->name('create')->defaults('description', 'New service kit');
            Route::get('lookup', 'lookup')->name('lookup')->defaults('description', 'Find a kit to sell');
            Route::post('suggest', 'suggest')->name('suggest')->defaults('description', 'Let the system suggest the parts of a kit');
            Route::post('/', 'store')->name('store')->defaults('description', 'Save a service kit');
            Route::get('{kit}/edit', 'edit')->name('edit')->defaults('description', 'Change a service kit');
            Route::post('{kit}/work-out', 'workOut')->name('work-out')->defaults('description', 'Work out the price of a kit');
            Route::patch('{kit}', 'update')->name('update')->defaults('description', 'Save changes to a service kit');
            Route::post('{kit}/copy', 'copy')->name('copy')->defaults('description', 'Copy a service kit');
            Route::post('{kit}/toggle', 'toggle')->name('toggle')->defaults('description', 'Stop or start selling a kit');
        });

        // Deposits on old units (battery, starter)
        Route::prefix('exchange-deposits')->name('exchange-deposits.')->controller(ExchangeDepositController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Exchange deposits held and old units here');
            Route::post('send', 'send')->name('send')->defaults('description', 'Send old units away');
            Route::post('{deposit}/give-back', 'giveBack')->name('give-back')->defaults('description', 'Give an exchange deposit back');
            Route::post('{deposit}/keep', 'keep')->name('keep')->defaults('description', 'Keep an exchange deposit that was never claimed');
        });

        // Parts ordered for one customer
        Route::prefix('special-orders')->name('special-orders.')->controller(SpecialOrderController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Parts ordered for customers');
            Route::post('/', 'store')->name('store')->defaults('description', 'Order a part for a customer');
            Route::post('{special}/told', 'told')->name('told')->defaults('description', 'Mark that the customer was told');
            Route::post('{special}/cancel', 'cancel')->name('cancel')->defaults('description', 'Cancel a part ordered for a customer');
        });

        // Price lists
        Route::post('clear-out/{row}', [StockHealthController::class, 'clearOut'])->name('clear-out.store')->defaults('description', 'Lower the price of stock that stands still');
        Route::prefix('price-rules')->name('price-rules.')->controller(PriceRuleController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Price rules');
            Route::get('try', 'try')->name('try')->defaults('description', 'Try the price of a part');
            Route::post('/', 'store')->name('store')->defaults('description', 'Add a price rule');
            Route::patch('{rule}', 'update')->name('update')->defaults('description', 'Change a price rule');
            Route::post('{rule}/move', 'move')->name('move')->defaults('description', 'Change the order of price rules');
            Route::delete('{rule}', 'destroy')->name('destroy')->defaults('description', 'Delete a price rule');
        });
        Route::get('price-lists', [PriceListController::class, 'index'])->name('price-lists.index')->defaults('description', 'Selling price lists');
        Route::post('price-lists', [PriceListController::class, 'store'])->name('price-lists.store')->defaults('description', 'Create a price list');
        Route::get('price-lists/{priceList}', [PriceListController::class, 'show'])->name('price-lists.show')->defaults('description', 'Price list detail');
        Route::post('price-lists/{priceList}/planned', [PriceListController::class, 'plan'])->name('price-lists.planned.store')->defaults('description', 'Plan new prices from a later day');
        Route::delete('price-lists/{priceList}/planned', [PriceListController::class, 'unplan'])->name('price-lists.planned.destroy')->defaults('description', 'Take planned prices back');
        Route::post('price-lists/{priceList}/items', [PriceListController::class, 'storeItem'])->name('price-lists.items.store')->defaults('description', 'Set a part price');
        Route::patch('price-lists/{priceList}/items/{item}', [PriceListController::class, 'updateItem'])->name('price-lists.items.update')->defaults('description', 'Update a part price');
        Route::delete('price-lists/{priceList}/items/{item}', [PriceListController::class, 'destroyItem'])->name('price-lists.items.destroy')->defaults('description', 'Remove a part price');

        // Promotions
        Route::get('promotions', [PromotionController::class, 'index'])->name('promotions.index')->defaults('description', 'Promotions & discounts');
        Route::post('promotions', [PromotionController::class, 'store'])->name('promotions.store')->defaults('description', 'Create a promotion');
        Route::post('promotions/{promotion}/toggle', [PromotionController::class, 'toggle'])->name('promotions.toggle')->defaults('description', 'Activate/deactivate a promotion');
        // Lay-bys
        Route::get('laybys', [LaybyController::class, 'index'])->name('laybys.index')->defaults('description', 'Lay-by management');
        Route::get('laybys/export', [LaybyController::class, 'export'])->name('laybys.export')->defaults('description', 'Export lay-bys');
        Route::get('laybys/create', [LaybyController::class, 'create'])->name('laybys.create')->defaults('description', 'New lay-by');
        Route::get('laybys/{layby}', [LaybyController::class, 'show'])->name('laybys.show')->defaults('description', 'Lay-by detail and payments');
        Route::post('laybys', [LaybyController::class, 'store'])->name('laybys.store')->defaults('description', 'Create a lay-by');
        Route::post('laybys/{layby}/payment', [LaybyController::class, 'addPayment'])->name('laybys.payment')->defaults('description', 'Record a lay-by payment');
        Route::post('laybys/{layby}/goods', [LaybyController::class, 'goods'])->name('laybys.goods')->defaults('description', 'Put the goods on an older lay-by');
        Route::post('laybys/{layby}/hand-over', [LaybyController::class, 'handOver'])->name('laybys.hand-over')->defaults('description', 'Hand over a paid lay-by and make its invoice');
        Route::post('laybys/{layby}/cancel', [LaybyController::class, 'cancel'])->name('laybys.cancel')->defaults('description', 'Cancel a lay-by and give money back');
        // Delivery notes
        Route::get('delivery-notes', [DeliveryNoteController::class, 'index'])->name('delivery-notes.index')->defaults('description', 'Delivery notes');
        Route::get('delivery-notes/export', [DeliveryNoteController::class, 'export'])->name('delivery-notes.export')->defaults('description', 'Export delivery notes');
        Route::get('delivery-notes/customer-lookup', [DeliveryNoteController::class, 'customerLookup'])->name('delivery-notes.customer-lookup')->defaults('description', 'Find the customer of a delivery');
        Route::get('delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'show'])->name('delivery-notes.show')->defaults('description', 'Delivery note detail');
        Route::post('delivery-notes', [DeliveryNoteController::class, 'store'])->name('delivery-notes.store')->defaults('description', 'Create a delivery note');
        Route::post('delivery-notes/{deliveryNote}/transition', [DeliveryNoteController::class, 'transition'])->name('delivery-notes.transition')->defaults('description', 'Update delivery status');
    });

    // ── Finance & Accounts module ────────────────────────────────────────
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('invoices', [DocumentListController::class, 'invoices'])->name('invoices.index')->defaults('description', 'All invoices and what is unpaid');
        Route::get('credit-notes', [DocumentListController::class, 'creditNotes'])->name('credit-notes.index')->defaults('description', 'All credit notes and refunds');
        // Money centre: the owner's five questions and everyday money out
        Route::get('today', [MoneyTodayController::class, 'show'])->name('today')->defaults('description', 'Money today');
        Route::get('owed-to-us', [OwedToUsController::class, 'index'])->name('owed-to-us.index')->defaults('description', 'Who owes us');
        Route::get('owed-to-us/export', [OwedToUsController::class, 'export'])->name('owed-to-us.export')->defaults('description', 'Download who owes us');
        Route::post('owed-to-us/statements', [OwedToUsController::class, 'statements'])->name('statements.run')->defaults('description', 'Send statements to everybody who owes');
        Route::get('owed-to-us/{customer}/reminder', [OwedToUsController::class, 'reminder'])->name('owed-to-us.reminder')->defaults('description', 'Reminder texts for a customer');
        Route::post('owed-to-us/{customer}/reminder', [OwedToUsController::class, 'remind'])->name('owed-to-us.remind')->defaults('description', 'Send a reminder to pay');
        Route::post('owed-to-us/{customer}/promise', [OwedToUsController::class, 'promise'])->name('owed-to-us.promise')->defaults('description', 'Write down a promise to pay');
        Route::get('we-owe', [WeOweController::class, 'index'])->name('we-owe.index')->defaults('description', 'Whom we owe');
        Route::get('we-owe/export', [WeOweController::class, 'export'])->name('we-owe.export')->defaults('description', 'Download whom we owe');
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index')->defaults('description', 'Expenses');
        Route::get('expenses/export', [ExpenseController::class, 'export'])->name('expenses.export')->defaults('description', 'Download expenses');
        Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create')->defaults('description', 'Record an expense');
        Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store')->defaults('description', 'Save an expense');
        Route::get('expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show')->defaults('description', 'One expense');
        Route::get('expenses/{expense}/slip', [ExpenseController::class, 'slip'])->name('expenses.slip')->defaults('description', 'Photo of the slip');
        Route::post('expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('expenses.cancel')->defaults('description', 'Cancel an expense');
        Route::get('expense-kinds', [ExpenseKindController::class, 'index'])->name('expense-kinds.index')->defaults('description', 'Kinds of expense');
        Route::post('expense-kinds', [ExpenseKindController::class, 'store'])->name('expense-kinds.store')->defaults('description', 'Add a kind of expense');
        Route::patch('expense-kinds/{kind}', [ExpenseKindController::class, 'update'])->name('expense-kinds.update')->defaults('description', 'Change a kind of expense');
        Route::get('repeating-bills', [RepeatingBillController::class, 'index'])->name('repeating-bills.index')->defaults('description', 'Bills that repeat');
        Route::post('repeating-bills', [RepeatingBillController::class, 'store'])->name('repeating-bills.store')->defaults('description', 'Add a bill that repeats');
        Route::patch('repeating-bills/{bill}', [RepeatingBillController::class, 'update'])->name('repeating-bills.update')->defaults('description', 'Change or stop a bill that repeats');
        Route::post('repeating-bills/{bill}/skip', [RepeatingBillController::class, 'skip'])->name('repeating-bills.skip')->defaults('description', 'Nothing to pay this month');
        Route::get('takings', [CashController::class, 'takings'])->name('takings.index')->defaults('description', 'Bank the takings');
        Route::post('takings', [CashController::class, 'bankTakings'])->name('takings.store')->defaults('description', 'Save takings taken to the bank');
        Route::post('takings/move', [CashController::class, 'moveForeign'])->name('takings.move')->defaults('description', 'Bank or change money of another currency');
        Route::post('takings/count', [CashController::class, 'countTill'])->name('takings.count')->defaults('description', 'Count the till');
        Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index')->defaults('description', 'Cashier shifts');
        Route::post('shifts', [ShiftController::class, 'open'])->name('shifts.open')->defaults('description', 'Start a shift');
        Route::get('shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show')->defaults('description', 'Look at one shift');
        Route::post('shifts/{shift}/safe', [ShiftController::class, 'drop'])->name('shifts.drop')->defaults('description', 'Put money of a shift in the safe');
        Route::post('shifts/{shift}/end', [ShiftController::class, 'close'])->name('shifts.close')->defaults('description', 'End a shift');
        Route::put('shifts/{shift}/count', [ShiftController::class, 'correct'])->name('shifts.correct')->defaults('description', 'See and correct the shifts of everybody');
        Route::get('petty-cash', [CashController::class, 'petty'])->name('petty-cash.index')->defaults('description', 'Petty cash');
        Route::post('petty-cash/top-up', [CashController::class, 'topUp'])->name('petty-cash.top-up')->defaults('description', 'Top up petty cash');
        Route::post('petty-cash/count', [CashController::class, 'countPetty'])->name('petty-cash.count')->defaults('description', 'Count petty cash');
        Route::get('owner-money', [CashController::class, 'owner'])->name('owner-money.index')->defaults('description', 'Owner’s money');
        Route::post('owner-money', [CashController::class, 'ownerStore'])->name('owner-money.store')->defaults('description', 'Save owner’s money in or out');
        Route::post('cash-movements/{movement}/cancel', [CashController::class, 'cancel'])->name('cash-movements.cancel')->defaults('description', 'Cancel a cash entry');
        Route::get('reports/expenses', [MoneyTodayController::class, 'expenses'])->name('reports.expenses')->defaults('description', 'Where the money went');

        // Chart of accounts + periods
        Route::get('coa', [ChartOfAccountsController::class, 'index'])->name('coa.index')->defaults('description', 'Chart of accounts');
        Route::get('periods', [PeriodController::class, 'index'])->name('periods.index')->defaults('description', 'Financial periods');
        Route::post('periods/{period}/transition', [PeriodController::class, 'transition'])->name('periods.transition')->defaults('description', 'Open, close or lock a period');

        Route::post('years/{year}/close', [PeriodController::class, 'closeYear'])->name('periods.close-year')->defaults('description', 'Close a financial year for good');

        // Departments, budgets, things we own, entries that repeat (7.14)
        Route::get('reports/departments', [ReportController::class, 'departments'])->name('reports.departments')->defaults('description', 'Result of each department');
        Route::get('reports/budget', [BudgetController::class, 'compare'])->name('reports.budget')->defaults('description', 'Budget and real');
        Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index')->defaults('description', 'Budget');
        Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store')->defaults('description', 'Make a new budget');
        Route::put('budgets/{budget}', [BudgetController::class, 'update'])->name('budgets.update')->defaults('description', 'Save amounts of the budget');
        Route::post('budgets/{budget}/fill', [BudgetController::class, 'fill'])->name('budgets.fill')->defaults('description', 'Fill in the budget from last year');
        Route::get('things-we-own', [AssetController::class, 'index'])->name('assets.index')->defaults('description', 'Things we own');
        Route::post('things-we-own', [AssetController::class, 'store'])->name('assets.store')->defaults('description', 'Add something we own');
        Route::patch('things-we-own/{asset}', [AssetController::class, 'update'])->name('assets.update')->defaults('description', 'Change something we own');
        Route::post('things-we-own/{asset}/gone', [AssetController::class, 'gone'])->name('assets.gone')->defaults('description', 'Something we owned is sold or thrown away');
        Route::get('entries-that-repeat', [StandingEntryController::class, 'index'])->name('standing-entries.index')->defaults('description', 'Entries that repeat');
        Route::post('entries-that-repeat', [StandingEntryController::class, 'store'])->name('standing-entries.store')->defaults('description', 'Add an entry that repeats');
        Route::post('entries-that-repeat/{entry}/stop', [StandingEntryController::class, 'stop'])->name('standing-entries.stop')->defaults('description', 'Stop an entry that repeats');

        // General ledger + journals
        Route::get('gl', [GeneralLedgerController::class, 'index'])->name('gl.index')->defaults('description', 'General ledger enquiry');
        Route::get('journals', [JournalController::class, 'index'])->name('journals.index')->defaults('description', 'Journal register');
        Route::get('journals/export', [JournalController::class, 'export'])->name('journals.export')->defaults('description', 'Export the journal register');
        Route::get('journals/create', [JournalController::class, 'create'])->name('journals.create')->defaults('description', 'Capture a manual journal');
        Route::post('journals', [JournalController::class, 'store'])->name('journals.store')->defaults('description', 'Post a manual journal');
        Route::get('journals/{journal}', [JournalController::class, 'show'])->name('journals.show')->defaults('description', 'Journal detail');
        Route::post('journals/{journal}/reverse', [JournalController::class, 'reverse'])->name('journals.reverse')->defaults('description', 'Reverse a manual journal');

        // Accounts receivable
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index')->defaults('description', 'Customer receipts & AR ageing');
        Route::get('receipts/create', [ReceiptController::class, 'create'])->name('receipts.create')->defaults('description', 'Capture a customer receipt');
        Route::get('receipts/customer-lookup', [ReceiptController::class, 'customerLookup'])->name('receipts.customer-lookup')->defaults('description', 'Customer & open-invoice lookup');
        Route::get('receipts/export', [ReceiptController::class, 'export'])->name('receipts.export')->defaults('description', 'Export customer receipts');
        Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show')->defaults('description', 'Customer receipt detail and allocations');
        Route::post('receipts', [ReceiptController::class, 'store'])->name('receipts.store')->defaults('description', 'Post a customer receipt');

        // Accounts payable + payment run
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index')->defaults('description', 'Supplier payments & AP ageing');
        Route::get('payments/create', [PaymentController::class, 'create'])->name('payments.create')->defaults('description', 'Capture a supplier payment');
        Route::get('payments/supplier-lookup', [PaymentController::class, 'supplierLookup'])->name('payments.supplier-lookup')->defaults('description', 'Supplier & open-invoice lookup');
        Route::get('payments/export', [PaymentController::class, 'export'])->name('payments.export')->defaults('description', 'Export supplier payments');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show')->defaults('description', 'Supplier payment detail and allocations');
        Route::post('payments', [PaymentController::class, 'store'])->name('payments.store')->defaults('description', 'Post a supplier payment');
        Route::get('payment-run', [PaymentController::class, 'runIndex'])->name('payment-run.index')->defaults('description', 'Batch payment run');
        Route::post('payment-run', [PaymentController::class, 'runExecute'])->name('payment-run.execute')->defaults('description', 'Execute a batch payment run');

        // For the accountant
        Route::get('accountant', [AccountantController::class, 'index'])->name('accountant.index')->defaults('description', 'For the accountant');
        Route::get('accountant/pack', [AccountantController::class, 'pack'])->middleware('throttle:20,1')->name('accountant.download.pack')->defaults('description', 'Download the month for the accountant');
        Route::get('accountant/audit', [AccountantController::class, 'audit'])->middleware('throttle:6,1')->name('accountant.download.audit')->defaults('description', 'Download the pack for the auditor');
        Route::get('accountant/journals', [AccountantController::class, 'journals'])->middleware('throttle:20,1')->name('accountant.download.journals')->defaults('description', 'Download journals for the program of the accountant');
        Route::get('accountant/people', [AccountantController::class, 'people'])->middleware('throttle:20,1')->name('accountant.download.people')->defaults('description', 'Download customers or suppliers for the accountant');
        Route::put('accountant/codes', [AccountantController::class, 'codes'])->name('accountant.codes')->defaults('description', 'Save the account numbers of the accountant');

        // VAT returns
        Route::get('vat', [VatController::class, 'index'])->name('vat.index')->defaults('description', 'VAT returns');
        Route::post('vat/generate', [VatController::class, 'generate'])->name('vat.generate')->defaults('description', 'Generate a VAT return');
        Route::post('vat/{vatReturn}/transition', [VatController::class, 'transition'])->name('vat.transition')->defaults('description', 'Submit or pay a VAT return');

        // Financial reports
        Route::get('reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial-balance')->defaults('description', 'Trial balance');
        Route::get('reports/income-statement', [ReportController::class, 'incomeStatement'])->name('reports.income-statement')->defaults('description', 'Income statement (P&L)');
        Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet'])->name('reports.balance-sheet')->defaults('description', 'Balance sheet');

        // Cash & bank
        Route::get('bank', [BankController::class, 'index'])->name('bank.index')->defaults('description', 'Cash & bank management');
        Route::post('bank', [BankController::class, 'store'])->name('bank.store')->defaults('description', 'Add a bank account');
        Route::post('bank/{bankAccount}/lines', [BankController::class, 'addLine'])->name('bank.lines.store')->defaults('description', 'Add a statement line');
        Route::get('bank/customer-lookup', [ReceiptController::class, 'customerLookup'])->name('bank.customer-lookup')->defaults('description', 'Find the customer who paid');
        Route::patch('bank/{bankAccount}', [BankController::class, 'update'])->name('bank.update')->defaults('description', 'Change a bank account');
        Route::post('bank/{bankAccount}/balance', [BankController::class, 'balance'])->name('bank.balance')->defaults('description', 'Save what the bank says there is');
        Route::post('bank/{bankAccount}/finish', [BankController::class, 'finish'])->name('bank.finish')->defaults('description', 'Bank and books agree up to this day');
        Route::get('bank/lines/{line}/search', [BankController::class, 'search'])->name('bank.lines.search')->defaults('description', 'Find an entry for a statement line');
        Route::post('bank/lines/{line}/match', [BankController::class, 'match'])->name('bank.match')->defaults('description', 'Match a statement line with the books');
        Route::post('bank/lines/{line}/unmatch', [BankController::class, 'unmatch'])->name('bank.unmatch')->defaults('description', 'Open a matched statement line again');
        Route::post('bank/lines/{line}/write-down', [BankController::class, 'writeDown'])->name('bank.write-down')->defaults('description', 'Write down what a statement line was');
        Route::post('bank/{bankAccount}/import', [BankController::class, 'import'])->name('bank.import.store')->defaults('description', 'Load a bank statement');
        Route::post('bank/{bankAccount}/import/columns', [BankController::class, 'columns'])->name('bank.import.columns')->defaults('description', 'Say what the columns of a bank statement are');
        Route::delete('bank/import/file', [BankController::class, 'cancelFile'])->name('bank.import.cancel')->defaults('description', 'Leave a bank statement');
        Route::delete('bank/import/{load}', [BankController::class, 'takeBack'])->name('bank.import.take-back')->defaults('description', 'Take back a bank statement');
    });

    // ── Workshop module ──────────────────────────────────────────────────
    Route::prefix('workshop')->name('workshop.')->group(function () {
        Route::controller(WorkshopOverviewController::class)->group(function () {
            Route::get('/', 'dashboard')->name('dashboard')->defaults('description', 'The workshop in one view');
            Route::get('activity', 'activity')->name('activity')->defaults('description', 'What happened to which job');
            Route::get('reception', 'reception')->name('reception')->defaults('description', 'Reception: cars that come in');
        });
        Route::controller(WorkshopQueueController::class)->group(function () {
            Route::get('estimates', 'estimates')->name('estimates.index')->defaults('description', 'All quotations of the workshop');
            Route::get('estimates/waiting', 'waiting')->name('estimates.waiting')->defaults('description', 'Quotations that wait for the customer');
            Route::get('outside', 'outside')->name('outside.index')->defaults('description', 'Work that other businesses do for jobs');
            Route::get('parts/issued', 'issued')->name('parts.issued')->defaults('description', 'Parts handed to jobs and put back');
            Route::get('history', 'history')->name('history')->defaults('description', 'Earlier visits of all cars');
            Route::get('comebacks', 'comebacks')->name('comebacks')->defaults('description', 'Cars that came back for the same problem');
            Route::get('quality', 'quality')->name('quality')->defaults('description', 'Cars that wait for the final check');
            Route::get('ready', 'ready')->name('ready')->defaults('description', 'Cars ready for collection');
            Route::get('handover', 'handover')->name('handover.index')->defaults('description', 'Cars that were handed over');
            Route::post('handover/{job}', 'giveBack')->name('handover.store')->defaults('description', 'Give a finished car back');
        });
        Route::controller(InspectionController::class)->group(function () {
            Route::get('inspections', 'index')->name('inspections.index')->defaults('description', 'Inspections and findings');
            Route::post('jobs/{job}/inspections', 'store')->name('inspections.store')->defaults('description', 'Start an inspection');
            Route::put('inspections/{inspection}', 'update')->name('inspections.update')->defaults('description', 'Save an inspection');
            Route::post('jobs/{job}/findings', 'finding')->name('findings.store')->defaults('description', 'Write down what is wrong with a car');
            Route::post('findings/{finding}', 'decide')->name('findings.decide')->defaults('description', 'Say what to do with a finding');
        });
        Route::controller(PlanningController::class)->group(function () {
            Route::get('schedule', 'schedule')->name('schedule')->defaults('description', 'Technicians and their week');
            Route::get('assignments', 'assignments')->name('assignments.index')->defaults('description', 'Who works on what');
            Route::patch('assignments/{job}', 'assign')->name('assignments.job')->defaults('description', 'Give a job a technician and a bay');
            Route::patch('assignments/task/{labour}', 'assignTask')->name('assignments.task')->defaults('description', 'Give a task to a technician');
        });
        Route::controller(WorkshopSetupController::class)->group(function () {
            Route::get('services', 'services')->name('services.index')->defaults('description', 'Service catalogue');
            Route::post('services/{service?}', 'saveService')->whereNumber('service')->name('services.save')->defaults('description', 'Save a service');
            Route::post('service-kinds/{category?}', 'saveCategory')->whereNumber('category')->name('services.kinds.save')->defaults('description', 'Save a kind of service');
            Route::delete('service-kinds/{category}', 'dropCategory')->name('services.kinds.drop')->defaults('description', 'Take away a kind of service');
            Route::post('jobs/{job}/services', 'addToJob')->name('jobs.services.store')->defaults('description', 'Put a service on a job');
            Route::get('packages', 'packages')->name('packages.index')->defaults('description', 'Service packages');
            Route::get('inspection-templates', 'templates')->name('templates.index')->defaults('description', 'Inspection templates');
            Route::post('inspection-templates/{template?}', 'saveTemplate')->whereNumber('template')->name('templates.save')->defaults('description', 'Save an inspection template');
            Route::get('bays', 'bays')->name('bays.index')->defaults('description', 'Workshop bays');
            Route::post('bays/{bay?}', 'saveBay')->whereNumber('bay')->name('bays.save')->defaults('description', 'Save a workshop bay');
            Route::get('providers', 'providers')->name('providers.index')->defaults('description', 'Businesses that do work for us');
            Route::post('providers', 'setProvider')->name('providers.save')->defaults('description', 'Mark a supplier as doing outside work');
        });

        // Technician board
        Route::get('board', [BoardController::class, 'index'])->name('board')->defaults('description', 'Technician job board');

        // Bookings
        Route::prefix('bookings')->name('bookings.')->controller(BookingController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Bookings: the diary of the workshop');
            Route::get('create', 'create')->name('create')->defaults('description', 'Book a day for a car');
            Route::post('/', 'store')->name('store')->defaults('description', 'Save a booking');
            Route::patch('{job}', 'update')->name('update')->defaults('description', 'Change a booking');
            Route::post('{job}/here', 'here')->name('here')->defaults('description', 'The booked car is here');
            Route::post('{job}/no-show', 'didNotCome')->name('no-show')->defaults('description', 'The booked car did not come');
            Route::post('{job}/reminded', 'reminded')->name('reminded')->defaults('description', 'Mark a customer as reminded');
        });

        Route::prefix('follow-ups')->name('follow-ups.')->controller(FollowUpController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Follow-ups: customers to call again');
            Route::post('cars/{vehicle}', 'contact')->name('contact')->defaults('description', 'Write down that a customer was asked');
            Route::post('customers/{customer}/never', 'never')->name('never')->defaults('description', 'Take a customer off the follow-up lists');
        });

        // Vehicles
        Route::get('vehicles', [VehicleController::class, 'index'])->name('vehicles.index')->defaults('description', 'Vehicle registry');
        Route::get('vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create')->defaults('description', 'Register a vehicle');
        Route::get('vehicles/customer-lookup', [VehicleController::class, 'customerLookup'])->name('vehicles.customer-lookup')->defaults('description', 'Customer lookup');
        Route::post('vehicles/disc', [VehicleController::class, 'disc'])->name('vehicles.disc')->defaults('description', 'Read a scanned licence disc');
        Route::post('vehicles', [VehicleController::class, 'store'])->name('vehicles.store')->defaults('description', 'Save a vehicle');
        Route::get('vehicles/models', [VehicleController::class, 'models'])->name('vehicles.models')->defaults('description', 'Models of a make for the car form');
        Route::patch('vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update')->defaults('description', 'Change a car and when it is due');
        Route::get('vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show')->defaults('description', 'Vehicle & service history');

        // The mechanics' own screen, and photos on a job
        Route::prefix('my-jobs')->name('my-jobs.')->controller(MyJobsController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'My jobs: the mechanics’ own screen');
            Route::post('enter', 'enter')->name('enter')->defaults('description', 'Choose your name and give your PIN');
            Route::post('leave', 'leave')->name('leave')->defaults('description', 'Give the tablet to somebody else');
            Route::post('day', 'day')->name('day')->defaults('description', 'Start or end the working day');
            Route::post('{job}/start', 'start')->name('start')->defaults('description', 'Start the clock on a job');
            Route::post('{job}/pause', 'pause')->name('pause')->defaults('description', 'Stop the clock on a job');
            Route::post('{job}/finish', 'finish')->name('finish')->defaults('description', 'Finish a job as mechanic');
            Route::post('{job}/found', 'found')->name('found')->defaults('description', 'Tell the office what was found on a car');
            Route::get('{job}/parts', 'parts')->name('parts')->defaults('description', 'Parts that fit the car, for a mechanic');
            Route::post('{job}/need-part', 'needPart')->name('need-part')->defaults('description', 'Ask for a part as mechanic');
        });
        Route::post('jobs/{job}/check-in', [JobCheckController::class, 'checkIn'])->name('checks.in')->defaults('description', 'Check a car in: what is in it and marks on it');
        Route::post('jobs/{job}/final-check', [JobCheckController::class, 'final'])->name('checks.final')->defaults('description', 'Final check before a car leaves');
        Route::post('jobs/{job}/collected', [JobCheckController::class, 'collected'])->name('checks.collected')->defaults('description', 'Write down who collected a car');
        Route::get('jobs/{job}/print/{what}', [JobCheckController::class, 'print'])->whereIn('what', ['card', 'checkin', 'release'])->name('jobs.print')->defaults('description', 'Print a job card, check-in sheet or release note');
        Route::post('jobs/{job}/notes', [JobNoteController::class, 'store'])->name('notes.store')->defaults('description', 'Add a photo or a note to a job');
        Route::post('notes/{note}/handled', [JobNoteController::class, 'handled'])->name('notes.handled')->defaults('description', 'Mark something a mechanic found as done');
        Route::get('notes/{note}/photo', [JobNoteController::class, 'photo'])->name('notes.photo')->defaults('description', 'Open a photo of a job');

        // Labour codes + technicians
        Route::get('labour', [LabourCodeController::class, 'index'])->name('labour.index')->defaults('description', 'Labour codes & rates');
        Route::post('labour', [LabourCodeController::class, 'store'])->name('labour.store')->defaults('description', 'Create a labour code');
        Route::patch('labour/{labourCode}', [LabourCodeController::class, 'update'])->name('labour.update')->defaults('description', 'Update a labour code');
        Route::post('labour/{labourCode}/rates', [LabourCodeController::class, 'storeRate'])->name('labour.rates.store')->defaults('description', 'Set a make-specific rate');

        Route::get('technicians', [TechnicianController::class, 'index'])->name('technicians.index')->defaults('description', 'Technicians');
        Route::get('technicians/{technician}', [TechnicianController::class, 'show'])->name('technicians.show')->defaults('description', 'Technician profile, jobs and time');
        Route::post('technicians', [TechnicianController::class, 'store'])->name('technicians.store')->defaults('description', 'Add a technician');
        Route::post('technicians/{technician}/pin', [TechnicianController::class, 'pin'])->name('technicians.pin')->defaults('description', 'Give a mechanic a PIN');
        Route::patch('technicians/{technician}', [TechnicianController::class, 'update'])->name('technicians.update')->defaults('description', 'Update a technician');

        // Job cards
        Route::get('jobs', [JobCardController::class, 'index'])->name('jobs.index')->defaults('description', 'Job cards');
        Route::get('jobs/create', [JobCardController::class, 'create'])->name('jobs.create')->defaults('description', 'Open a job card');
        Route::get('jobs/vehicle-lookup', [JobCardController::class, 'vehicleLookup'])->name('jobs.vehicle-lookup')->defaults('description', 'Vehicle lookup');
        Route::get('jobs/part-lookup', [JobCardController::class, 'partLookup'])->name('jobs.part-lookup')->defaults('description', 'Part lookup');
        Route::post('jobs', [JobCardController::class, 'store'])->name('jobs.store')->defaults('description', 'Save a job card');
        Route::get('jobs/{job}', [JobCardController::class, 'show'])->name('jobs.show')->defaults('description', 'Job card detail');
        Route::patch('jobs/{job}', [JobCardController::class, 'update'])->name('jobs.update')->defaults('description', 'Update a job card');
        Route::post('jobs/{job}/transition', [JobCardController::class, 'transition'])->name('jobs.transition')->defaults('description', 'Move a job through its lifecycle');
        Route::post('jobs/{job}/comeback', [JobCardController::class, 'comeback'])->name('jobs.comeback')->defaults('description', 'Say whether a car is back for the same problem');
        Route::post('jobs/{job}/no-charge', [JobCardController::class, 'noCharge'])->name('jobs.no-charge')->defaults('description', 'Do a job without charging the customer');
        Route::post('jobs/{job}/labour', [JobCardController::class, 'addLabour'])->name('jobs.labour.store')->defaults('description', 'Add labour to a job');
        Route::delete('jobs/{job}/labour/{labour}', [JobCardController::class, 'removeLabour'])->name('jobs.labour.destroy')->defaults('description', 'Remove labour');
        Route::post('jobs/{job}/parts', [JobCardController::class, 'requestPart'])->name('jobs.parts.store')->defaults('description', 'Add a part to a job');
        Route::post('jobs/{job}/kits', [JobCardController::class, 'addKit'])->name('jobs.kits.store')->defaults('description', 'Add a service kit to a job');
        Route::post('jobs/{job}/parts/{part}/issue', [JobCardController::class, 'issuePart'])->name('jobs.parts.issue')->defaults('description', 'Issue a part from stock');
        Route::post('jobs/{job}/parts/{part}/return', [JobCardController::class, 'returnPart'])->name('jobs.parts.return')->defaults('description', 'Return a part to stock');
        Route::post('jobs/{job}/brought', [JobPartsController::class, 'brought'])->name('jobs.parts.brought')->defaults('description', 'Write down a part the customer brings');
        Route::get('jobs/{job}/buying', [JobPartsController::class, 'buying'])->name('parts.buying')->defaults('description', 'Suppliers and markup for buying a part for one job');
        Route::post('jobs/{job}/bought', [JobPartsController::class, 'bought'])->name('parts.bought')->defaults('description', 'Buy a part for one job');
        Route::get('parts', [JobPartsController::class, 'index'])->name('parts.index')->defaults('description', 'Parts for jobs: hand over, order, buy');
        Route::post('parts/{part}/hand-over', [JobPartsController::class, 'handOver'])->name('parts.hand-over')->defaults('description', 'Hand a part to the mechanic');
        Route::post('parts/{part}/order', [JobPartsController::class, 'order'])->name('jobs.parts.order')->defaults('description', 'Put a part for a job on What to order');
        Route::post('parts/{part}/ask-branch', [JobPartsController::class, 'askBranch'])->name('jobs.parts.ask-branch')->defaults('description', 'Ask another branch to send a part');
        Route::post('parts/{part}/not-needed', [JobPartsController::class, 'notNeeded'])->name('jobs.parts.not-needed')->defaults('description', 'Say that a part is not needed');
        Route::post('jobs/{job}/estimate-part', [EstimateController::class, 'part'])->name('estimates.part')->defaults('description', 'Put a part that is not on our list on an estimate');
        Route::post('jobs/{job}/agreed', [EstimateController::class, 'agreed'])->name('estimates.agreed')->defaults('description', 'Write down that the customer agreed without an estimate');
        Route::delete('estimates/{estimate}/{kind}/{line}', [EstimateController::class, 'removeLine'])->whereIn('kind', ['part', 'labour'])->name('estimates.line')->defaults('description', 'Take a line off an estimate');
        Route::post('estimates/{estimate}/send', [EstimateController::class, 'send'])->name('estimates.send')->defaults('description', 'Send an estimate to the customer');
        Route::post('estimates/{estimate}/answer', [EstimateController::class, 'answer'])->name('estimates.answer')->defaults('description', 'Write down what the customer said to an estimate');
        Route::get('estimates/{estimate}/print', [EstimateController::class, 'print'])->name('estimates.print')->defaults('description', 'Print an estimate');
        Route::post('jobs/{job}/outside', [OutsideWorkController::class, 'store'])->name('outside.store')->defaults('description', 'Add work that another business does');
        Route::post('outside/{labour}/bill', [OutsideWorkController::class, 'bill'])->name('outside.bill')->defaults('description', 'Write down the bill for outside work');
        Route::post('jobs/{job}/payer', [OutsideWorkController::class, 'payer'])->name('jobs.payer')->defaults('description', 'Say who pays for a job');
        Route::post('jobs/{job}/advised', [EstimateController::class, 'advise'])->name('advised.store')->defaults('description', 'Write down work for a later visit');
        Route::post('jobs/{job}/advised/{work}', [EstimateController::class, 'takeUp'])->name('advised.take-up')->defaults('description', 'Put advised work on a job');
        Route::delete('advised/{work}', [EstimateController::class, 'drop'])->name('advised.drop')->defaults('description', 'Take advised work off the list');
        Route::post('jobs/{job}/deposits', [JobDepositController::class, 'store'])->name('deposits.store')->defaults('description', 'Take a deposit on a job');
        Route::post('deposits/{deposit}/give-back', [JobDepositController::class, 'giveBack'])->name('deposits.give-back')->defaults('description', 'Give the deposit of a job back');
        Route::post('jobs/{job}/invoice', [JobCardController::class, 'invoice'])->name('jobs.invoice')->defaults('description', 'Invoice a completed job');

        Route::get('warranty', [WarrantyClaimController::class, 'index'])->name('warranty.index')->defaults('description', 'Warranty claims');
        Route::get('warranty/fitted', [WarrantyClaimController::class, 'lookup'])->name('warranty.fitted')->defaults('description', 'Find a fitted part for a claim');
        Route::get('warranty/{claim}', [WarrantyClaimController::class, 'show'])->name('warranty.show')->defaults('description', 'Warranty claim detail');
        Route::post('warranty', [WarrantyClaimController::class, 'store'])->name('warranty.store')->defaults('description', 'Raise a warranty claim');
        Route::post('warranty/{warrantyClaim}/transition', [WarrantyClaimController::class, 'transition'])->name('warranty.transition')->defaults('description', 'Progress a warranty claim');
    });

    // ── Reports & Analytics module ───────────────────────────────────────
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('franchise-fees', [FranchiseFeeController::class, 'index'])->name('franchise-fees')->defaults('description', 'What franchise shops owe for their sales');
        Route::get('franchise-fees/export', [FranchiseFeeController::class, 'export'])->name('franchise-fees.export')->defaults('description', 'Download the franchise fees');
        Route::get('group', GroupReportController::class)->name('group')->defaults('description', 'All companies together');
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard')->defaults('description', 'Executive dashboard');
        Route::get('sales', [SalesReportController::class, 'index'])->name('sales.index')->defaults('description', 'Sales reports');
        Route::get('inventory', [InventoryReportController::class, 'index'])->name('inventory.index')->defaults('description', 'Inventory reports');
        Route::get('customers', [CustomerReportController::class, 'index'])->name('customers.index')->defaults('description', 'Customer reports');
        Route::get('suppliers', [SupplierReportController::class, 'index'])->name('suppliers.index')->defaults('description', 'Supplier reports');
        Route::get('workshop', [WorkshopReportController::class, 'index'])->name('workshop.index')->defaults('description', 'Workshop reports');
        Route::controller(ReportListController::class)->group(function () {
            foreach ([
                'sales/history' => ['sales', 'sales.history', 'Every invoice of a period'], 'sales/customers' => ['customers', 'sales.customers', 'What each customer bought'],
                'suppliers/parts' => ['purchases', 'suppliers.parts', 'What was bought, by part'],
                'inventory/movements' => ['movements', 'inventory.movements', 'Stock movements by kind'], 'inventory/adjustments' => ['adjustments', 'inventory.adjustments', 'Stock corrections'], 'inventory/low' => ['low', 'inventory.low', 'Parts running low'], 'inventory/consumption' => ['consumption', 'inventory.consumption', 'Parts used'],
                'workshop/register' => ['register', 'workshop.register', 'All jobs of a period'], 'workshop/status' => ['status', 'workshop.status', 'Jobs by status'], 'workshop/revenue' => ['revenue', 'workshop.revenue', 'What the workshop invoiced'], 'workshop/technicians' => ['technicians', 'workshop.technicians', 'Work of each technician'],
                'workshop/utilisation' => ['utilisation', 'workshop.utilisation', 'Hours of each technician'], 'workshop/parts' => ['jobParts', 'workshop.parts', 'Parts used in jobs'], 'workshop/outsourced' => ['outsourced', 'workshop.outsourced', 'Work by other businesses'], 'workshop/vehicles' => ['vehicles', 'workshop.vehicles', 'Visits of each car'], 'workshop/comebacks' => ['comebacks', 'workshop.comebacks', 'Comebacks and claims'],
                'money/suppliers' => ['suppliers', 'money.suppliers', 'What we owe each supplier'], 'money/receipts' => ['receipts', 'money.receipts', 'Payments of customers'], 'money/outstanding' => ['outstanding', 'money.outstanding', 'Invoices that are not paid'],
            ] as $at => [$do, $name, $about]) {
                Route::get($at, $do)->name($name)->defaults('description', "Report: {$about}");
            }
        });

        Route::get('cashup', [CashupController::class, 'index'])->name('cashup')->defaults('description', 'Daily cash-up by method and cashier');
        Route::post('fiscal-day/close', [FiscalDayController::class, 'close'])->name('fiscal-day.close')->defaults('description', 'Close the fiscal day');
        Route::get('fiscal-day/{day}', [FiscalDayController::class, 'print'])->name('fiscal-day.print')->defaults('description', 'Print the report of a fiscal day');
        Route::get('cashup/print', [CashupController::class, 'print'])->name('cashup.print')->defaults('description', 'Print the daily cash-up');

        Route::get('scheduled', [ScheduledReportController::class, 'index'])->name('scheduled.index')->defaults('description', 'Scheduled reports');
        Route::post('scheduled', [ScheduledReportController::class, 'store'])->name('scheduled.store')->defaults('description', 'Create a scheduled report');
        Route::post('scheduled/{scheduledReport}/toggle', [ScheduledReportController::class, 'toggle'])->name('scheduled.toggle')->defaults('description', 'Activate/deactivate a schedule');
    });

    // ── Master-data CSV import wizard ────────────────────────────────────
    Route::prefix('imports')->name('imports.')->group(function () {
        $entities = ['stock', 'parts', 'catalogue', 'suppliers', 'customers'];
        Route::get('/', [DataImportController::class, 'index'])->name('index')->defaults('description', 'Data Upload hub — load parts & stock, supplier catalogues, suppliers, customers');
        Route::get('result/{import}', [DataImportController::class, 'result'])->name('result')->defaults('description', 'Results of a data upload');
        Route::get('{entity}/template', [DataImportController::class, 'template'])->name('template')->whereIn('entity', $entities)->defaults('description', 'Download an upload template');
        Route::get('{entity}', [DataImportController::class, 'show'])->name('show')->whereIn('entity', $entities)->defaults('description', 'Upload data from Excel/CSV');
        Route::post('{entity}/preview', [DataImportController::class, 'preview'])->name('preview')->whereIn('entity', $entities)->defaults('description', 'Preview an upload');
        Route::post('{entity}', [DataImportController::class, 'store'])->name('store')->whereIn('entity', $entities)->defaults('description', 'Commit an upload');
    });

    // Notification bell actions
    Route::post('/notifications/{id}/read', function (Request $request, string $id) {
        $request->user()->notifications()->where('id', $id)->first()?->markAsRead();

        return back();
    })->name('notifications.read')->defaults('description', 'Mark a notification as read');

    Route::post('/notifications/read-all', function (Request $request) {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    })->name('notifications.read-all')->defaults('description', 'Mark all notifications as read');

    // Command palette (Ctrl+K) search endpoint
    Route::get('/search', function (Request $request, GlobalSearchService $search) {
        return response()->json([
            'groups' => $search->search((string) $request->query('q', ''), $request->user()),
        ]);
    })->name('search.global')->defaults('description', 'Global command palette search');

    // In-app User Guide — step-by-step, page-by-page walkthroughs
    Route::get('/guide', [GuideController::class, 'index'])->name('guide.index')->defaults('description', 'User guide — how to use the system');
    Route::get('/guide/{section}', [GuideController::class, 'show'])->name('guide.show')->defaults('description', 'A section of the user guide');

    // In-app documentation viewer (page guides deep-link into the spec)
    // Hosted shops only (config/tenancy.php › hosted_screens).
    // Long work behind the screen: everybody their own
    Route::get('/work/{work}', [LongWorkController::class, 'show'])->whereNumber('work')->name('work.show');
    Route::get('/work/{work}/now', [LongWorkController::class, 'now'])->whereNumber('work')->name('work.now');
    Route::post('/work/{work}/here', [LongWorkController::class, 'here'])->whereNumber('work')->name('work.here');
    Route::get('/work/{work}/file', [LongWorkController::class, 'file'])->whereNumber('work')->name('work.file');
    Route::get('/help/ask', [HelpController::class, 'ask'])->name('help.ask');
    Route::post('/help/ask', [HelpController::class, 'send'])->middleware('throttle:10,10')->name('help.send');
    Route::post('/help/practice', [HelpController::class, 'practice'])->middleware('throttle:10,10')->name('help.practice');
    Route::get('/help/whats-new', [HelpDocsController::class, 'whatsNew'])->name('help.whats-new');
    Route::post('/support/leave', [HelpController::class, 'leave'])->name('support.leave');
    Route::prefix('my-business')->name('my-business.')->group(function () {
        Route::get('overview', [OverviewController::class, 'show'])->name('overview')->defaults('description', 'Overview of the whole business');
        Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index')->defaults('description', 'Alerts: unusual things that happened');
        Route::post('alerts/seen', [AlertController::class, 'seenAll'])->name('alerts.seen-all')->defaults('description', 'Mark all alerts as seen');
        Route::post('alerts/{alert}/seen', [AlertController::class, 'seen'])->name('alerts.seen')->defaults('description', 'Mark an alert as seen');
        Route::put('alerts/rules', [AlertController::class, 'rules'])->name('alerts.rules')->defaults('description', 'Choose what to be told');
        Route::prefix('connections')->name('connections.')->controller(ConnectionController::class)->group(function () {
            Route::get('/', 'index')->name('index')->defaults('description', 'Connections to other systems');
            Route::get('try', 'tryIt')->name('try')->defaults('description', 'Try a key by hand');
            Route::post('keys', 'storeKey')->name('keys.store')->defaults('description', 'Make a key for another program');
            Route::post('keys/{key}/stop', 'stopKey')->name('keys.stop')->defaults('description', 'Stop a key');
            Route::post('messages', 'storeHook')->name('messages.store')->defaults('description', 'Add an address that wants to know');
            Route::post('messages/{hook}/switch', 'switchHook')->name('messages.switch')->defaults('description', 'Switch an address on or off');
            Route::post('messages/{hook}/test', 'testHook')->name('messages.test')->defaults('description', 'Send a test message');
            Route::post('sent/{delivery}/again', 'again')->name('messages.again')->defaults('description', 'Send a message again');
            Route::post('files/look', 'look')->name('files.look')->defaults('description', 'See the key of an SFTP server');
            Route::post('files', 'storeFile')->name('files.store')->defaults('description', 'Add a file on a schedule');
            Route::post('files/{file}/run', 'runFile')->name('files.run')->defaults('description', 'Send or fetch a file now');
            Route::post('files/{file}/switch', 'stopFile')->name('files.switch')->defaults('description', 'Stop or start a file on a schedule');
        });
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index')->defaults('description', 'Approvals');
        Route::post('approvals/away', [ApprovalController::class, 'away'])->name('approvals.away')->defaults('description', 'Choose who approves when somebody is away');
        Route::delete('approvals/away/{standIn}', [ApprovalController::class, 'back'])->name('approvals.back')->defaults('description', 'Stop standing in');
        Route::post('approvals/{approval}', [ApprovalController::class, 'decide'])->name('approvals.decide')->defaults('description', 'Approve or decline');
        Route::get('rules', [RulesController::class, 'show'])->name('rules')->defaults('description', 'See the rules');
        Route::post('rules/steps', [ApprovalController::class, 'addStep'])->name('rules.steps.store')->defaults('description', 'Add somebody who must also approve');
        Route::delete('rules/steps/{step}', [ApprovalController::class, 'removeStep'])->name('rules.steps.destroy')->defaults('description', 'Take a step of approval away');
        Route::put('rules', [RulesController::class, 'update'])->name('rules.update')->defaults('description', 'Change the rules');
        Route::get('tax', [TaxController::class, 'show'])->name('tax')->defaults('description', 'VAT and the tax office');
        Route::get('fiscal', [FiscalController::class, 'show'])->name('fiscal')->defaults('description', 'Fiscal receipts and the tax office');
        Route::post('fiscal/who', [FiscalController::class, 'who'])->middleware('throttle:20,10')->name('fiscal.who')->defaults('description', 'Ask the tax office who we are');
        Route::post('fiscal/connect', [FiscalController::class, 'connect'])->middleware('throttle:20,10')->name('fiscal.connect')->defaults('description', 'Connect a branch with the tax office');
        Route::post('fiscal/start', [FiscalController::class, 'start'])->name('fiscal.start')->defaults('description', 'Choose the first day of fiscal receipts');
        Route::get('fiscal/sample', [FiscalController::class, 'sample'])->name('fiscal.sample')->defaults('description', 'Print a sample of a fiscal receipt');
        Route::post('fiscal/retry', [FiscalController::class, 'retry'])->middleware('throttle:20,10')->name('fiscal.retry')->defaults('description', 'Send waiting fiscal receipts now');
        Route::get('setup', [SetupController::class, 'show'])->name('setup')->defaults('description', 'First steps');
        Route::post('setup', [SetupController::class, 'later'])->name('setup.later')->defaults('description', 'Leave a first step for later');
        Route::get('data', [MyDataController::class, 'show'])->name('data')->defaults('description', 'My data');
        Route::post('data', [MyDataController::class, 'download'])->middleware('throttle:6,60')->name('data.download')->defaults('description', 'Download everything');
        Route::get('licence', [LicenceController::class, 'show'])->name('licence')->defaults('description', 'Licence of a shop on its own PC');
        Route::post('licence', [LicenceController::class, 'store'])->name('licence.store')->defaults('description', 'Load a licence');
        Route::get('plan', [MyPlanController::class, 'show'])->name('plan')->defaults('description', 'My plan: what we pay for SparesPro');
        Route::post('plan', [MyPlanController::class, 'change'])->name('plan.change')->defaults('description', 'Change our plan');
        Route::post('plan/addons', [MyPlanController::class, 'addAddon'])->name('plan.addon')->defaults('description', 'Buy an add-on');
        Route::delete('plan/addons/{item}', [MyPlanController::class, 'removeAddon'])->name('plan.addon-remove')->defaults('description', 'Stop an add-on');
        Route::post('plan/code', [MyPlanController::class, 'code'])->middleware('throttle:10,10')->name('plan.code')->defaults('description', 'Use a discount code');
        Route::post('plan/cancel', [MyPlanController::class, 'cancel'])->name('plan.cancel')->defaults('description', 'Stop using SparesPro');
        Route::post('plan/keep', [MyPlanController::class, 'keep'])->name('plan.keep')->defaults('description', 'Go on using SparesPro');
        Route::get('plan/invoices/{invoice}', [MyPlanController::class, 'invoice'])->name('plan.invoice')->defaults('description', 'Download a SparesPro invoice');
        Route::get('support', [HelpController::class, 'support'])->name('support')->defaults('description', 'Let SparesPro help');
        Route::post('support', [HelpController::class, 'allow'])->name('support.allow')->defaults('description', 'Let SparesPro in');
        Route::delete('support/{visit}', [HelpController::class, 'stop'])->name('support.stop')->defaults('description', 'End a SparesPro visit');
    });
    Route::post('/branch', [BranchSwitchController::class, 'one'])->name('branch.switch');
    Route::post('/branch/company', [BranchSwitchController::class, 'company'])->name('branch.company')->defaults('description', 'See all branches of a company');
    Route::post('/branch/all', [BranchSwitchController::class, 'all'])->name('branch.all')->defaults('description', 'See and work in every branch');
    Route::get('/help/docs/{path?}', [HelpDocsController::class, 'show'])
        ->where('path', '.*')
        ->name('help.docs.show')
        ->defaults('description', 'Read system documentation');
});
