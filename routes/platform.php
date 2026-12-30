<?php

use App\Platform\Http\Controllers\Console\BusinessController;
use App\Platform\Http\Controllers\Console\CountryController;
use App\Platform\Http\Controllers\Console\HomeController;
use App\Platform\Http\Controllers\Console\LoginController;
use App\Platform\Http\Controllers\Console\MoneyController;
use App\Platform\Http\Controllers\Console\OfficeController;
use App\Platform\Http\Controllers\Console\PlanController;
use App\Platform\Http\Controllers\DocumentCheckController;
use App\Platform\Http\Controllers\PaymentEventController;
use App\Platform\Http\Controllers\SiteController;
use App\Platform\Http\Middleware\ConsoleAccess;
use App\Platform\Services\Addresses;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Our own addresses: the public site and the console. They answer only when
| tenancy is on, and only at our web addresses (EnsureBusinessContext).
| A console route's name (without "platform.console.") is its permission:
| config/platform.php › roles.
*/

$base = config('tenancy.base_domain');

Route::domain($base)->name('platform.')->group(function () {
    // Printed QR codes point here, so they survive a change of a shop's web address.
    Route::get('/verify/{business}/document', [DocumentCheckController::class, 'show'])->middleware('throttle:60,1')->name('verify');

    // The web server asks this before it gets a certificate for a customer's own address.
    Route::get('/certificate-ok', fn (Request $r, Addresses $a) => response('', $a->known((string) $r->query('domain')) ? 200 : 404))->middleware('throttle:120,1')->name('certificate-ok');
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('/terms', [SiteController::class, 'terms'])->name('terms');
    Route::get('/privacy', [SiteController::class, 'privacy'])->name('privacy');
    Route::get('/find', [SiteController::class, 'find'])->name('find');
    Route::post('/find', [SiteController::class, 'mailShops'])->middleware('throttle:5,10');
    Route::get('/join/{code}', [SiteController::class, 'join'])->name('join');
    Route::get('/signup', [SiteController::class, 'signup'])->name('signup');
    Route::post('/signup', [SiteController::class, 'store'])->middleware('throttle:10,10');
    Route::get('/signup/{token}', [SiteController::class, 'confirm'])->name('signup.confirm');
    Route::post('/signup/{token}', [SiteController::class, 'finish'])->middleware('throttle:10,10');
});

Route::domain(config('tenancy.console_subdomain').'.'.$base)->name('platform.console.')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'password'])->middleware('throttle:10,5')->name('login.password');
    Route::get('/login/code', [LoginController::class, 'code'])->name('code');
    Route::post('/login/code', [LoginController::class, 'checkCode'])->middleware('throttle:10,5')->name('code.check');
    Route::get('/invite/{token}', [LoginController::class, 'invite'])->name('invite');
    Route::post('/invite/{token}', [LoginController::class, 'acceptInvite'])->middleware('throttle:10,5')->name('invite.accept');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::middleware(ConsoleAccess::class)->group(function () {
        Route::get('/', [HomeController::class, 'today'])->name('today');
        Route::get('/fiscal', [HomeController::class, 'fiscal'])->name('fiscal.index');
        Route::get('/health', [HomeController::class, 'health'])->name('health.index');

        Route::prefix('businesses')->name('businesses.')->group(function () {
            Route::get('/', [BusinessController::class, 'index'])->name('index');
            Route::post('/', [BusinessController::class, 'store'])->name('store');
            Route::get('/{business}', [BusinessController::class, 'show'])->name('show');
            Route::get('/{business}/service-report', [BusinessController::class, 'serviceReport'])->name('service-report');
            Route::get('/{business}/settings', [BusinessController::class, 'settings'])->name('settings');
            foreach (['plan' => 'plan', 'extend-trial' => 'extendTrial', 'pause' => 'pause', 'resume' => 'resume', 'close' => 'close', 'keep' => 'keep', 'addon' => 'addon',
                'discount' => 'discount', 'exception' => 'exception', 'note' => 'note', 'login-link' => 'loginLink', 'backup' => 'backup', 'ask-access' => 'askAccess', 'enter' => 'enter',
                'address' => 'address', 'address-change' => 'addressChange', 'test-copy' => 'testCopy', 'service' => 'service'] as $path => $method) {
                Route::post("/{business}/{$path}", [BusinessController::class, $method])->name($path);
            }
        });
        Route::prefix('money')->name('money.')->group(function () {
            Route::get('/', [MoneyController::class, 'index'])->name('index');
            Route::get('/export', [MoneyController::class, 'export'])->name('export');
            Route::post('/pay', [MoneyController::class, 'pay'])->name('pay');
            Route::post('/statement', [MoneyController::class, 'statement'])->name('statement');
            Route::post('/lines/{line}', [MoneyController::class, 'match'])->name('match');
            Route::get('/invoices/{invoice}', [MoneyController::class, 'pdf'])->name('pdf');
            Route::post('/invoices/{invoice}/credit', [MoneyController::class, 'credit'])->name('credit');
        });
        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('/plans/{plan?}', [PlanController::class, 'publish'])->name('plans.publish');
        Route::post('/addons/{addon?}', [PlanController::class, 'addon'])->name('plans.addon');
        Route::post('/codes', [PlanController::class, 'code'])->name('plans.code');

        Route::get('/countries', [CountryController::class, 'index'])->name('countries.index');
        Route::post('/countries', [CountryController::class, 'propose'])->name('countries.propose');
        Route::post('/countries/{change}', [CountryController::class, 'decide'])->name('countries.decide');
        Route::post('/countries/{change}/take-back', [CountryController::class, 'takeBack'])->name('countries.take-back');
        Route::get('/rules', [OfficeController::class, 'rules'])->name('rules.index');
        Route::post('/rules', [OfficeController::class, 'saveRules'])->name('rules.save');
        Route::get('/help', [OfficeController::class, 'help'])->name('help.index');
        Route::post('/help/{help}', [OfficeController::class, 'answer'])->name('help.answer');
        Route::get('/announcements', [OfficeController::class, 'announcements'])->name('announcements.index');
        Route::post('/announcements', [OfficeController::class, 'announce'])->name('announcements.store');
        Route::post('/announcements/{announcement}/stop', [OfficeController::class, 'stopAnnouncement'])->name('announcements.stop');
        Route::get('/partners', [OfficeController::class, 'partners'])->name('partners.index');
        Route::post('/partners/{partner?}', [OfficeController::class, 'savePartner'])->name('partners.save');
        Route::get('/partner', [OfficeController::class, 'partnerHome'])->name('partner.home');
        Route::get('/staff', [OfficeController::class, 'staff'])->name('staff.index');
        Route::post('/staff', [OfficeController::class, 'addStaff'])->name('staff.store');
        Route::post('/staff/{user}', [OfficeController::class, 'changeStaff'])->name('staff.change');
        Route::get('/approvals', [OfficeController::class, 'approvals'])->name('approvals.index');
        Route::post('/approvals/{approval}', [OfficeController::class, 'decide'])->name('approvals.decide');
        Route::post('/businesses/{business}/approval', [OfficeController::class, 'askApproval'])->name('approvals.ask');
        Route::get('/audit', [OfficeController::class, 'audit'])->name('audit.index');
    });
});

// Messages from the payment provider: no session, checked by signature.
Route::domain($base)->post('/payments/event', PaymentEventController::class)->name('platform.payments.event')
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:300,1');
