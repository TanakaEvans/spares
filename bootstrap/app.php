<?php

use App\Exceptions\ConnectionRefusedException;
use App\Exceptions\DomainException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\LimitReachedException;
use App\Exceptions\RequisitionException;
use App\Exceptions\ShiftException;
use App\Http\Controllers\UpController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApiAccess;
use App\Http\Middleware\EnforceRoutePermission;
use App\Http\Middleware\EnforceSubscription;
use App\Http\Middleware\EnsureBranchAccess;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureSafeSignIn;
use App\Http\Middleware\EnsureStillSignedIn;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HideCost;
use App\Http\Middleware\ReadFromCopy;
use App\Platform\Exceptions\AddressNotAvailableException;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Http\Middleware\EnsureBusinessContext;
use App\Platform\Http\Middleware\IdentifyBusiness;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/platform.php', __DIR__.'/../routes/web.php'],
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // For watching programs; without names, because nobody gets a permission for them.
            Route::get('/up/shop', [UpController::class, 'shop'])->middleware('throttle:60,1');
            Route::get('/up/deep', [UpController::class, 'deep'])->middleware('throttle:60,1');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Which shop is this? Before sessions, sign-in and everything else.
        $middleware->prepend(IdentifyBusiness::class);

        $middleware->web(prepend: [
            EnsureBusinessContext::class,
        ], append: [
            HideCost::class,
            EnsureStillSignedIn::class,
            EnsureSafeSignIn::class,
            HandleInertiaRequests::class,
            EnforceRoutePermission::class,
            EnsureBranchAccess::class,
            EnsureFeatureEnabled::class,
            ReadFromCopy::class,
            EnforceSubscription::class,
        ]);

        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'key' => ApiAccess::class,
        ]);
        $middleware->api(prepend: [EnsureBusinessContext::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->context(fn () => app()->runningInConsole() && ! app()->runningUnitTests() ? [] : ['code' => ErrorCode::current()]);
        // Another program gets every refusal in one form, in words that somebody can act on.
        $exceptions->render(fn (Throwable $e, Request $request) => ! $request->is('api/*') ? null : match (true) {
            $e instanceof ConnectionRefusedException => ApiAccess::no($e->error, $e->userMessage(), $e->status),
            $e instanceof DomainException => ApiAccess::no('refused', $e->userMessage(), 422),
            $e instanceof ValidationException => response()->json(['error' => ['code' => 'wrong_input', 'message' => $e->getMessage(), 'fields' => $e->errors()]], 422),
            $e instanceof InvalidArgumentException => ApiAccess::no('refused', $e->getMessage(), 422),
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiAccess::no('not_found', 'There is nothing here.', 404),
            $e instanceof HttpExceptionInterface => ApiAccess::no('refused', $e->getMessage() ?: 'Not possible.', $e->getStatusCode()),
            default => ApiAccess::no('fault', 'Something went wrong with us. Code: '.ErrorCode::current(), 500),
        });
        $exceptions->dontReport(ConnectionRefusedException::class);
        $exceptions->dontReport([RefusedException::class, AddressNotAvailableException::class]);
        $said = fn (DomainException $e, Request $request) => back()->withInput($request->except('password', 'password_confirmation'))->with('error', $e->userMessage());
        $exceptions->render(fn (RefusedException $e, Request $request) => $said($e, $request));
        $exceptions->render(fn (AddressNotAvailableException $e, Request $request) => $said($e, $request));
        $exceptions->dontReport(InsufficientStockException::class); // a message wherever goods leave, not a crash
        $exceptions->render(fn (InsufficientStockException $e, Request $request) => $request->expectsJson() && ! $request->inertia() ? response()->json(['message' => $e->userMessage()], 422) : $said($e, $request));
        $exceptions->dontReport(RequisitionException::class);
        $exceptions->render(fn (RequisitionException $e, Request $request) => $said($e, $request));
        $exceptions->dontReport(ShiftException::class);
        $exceptions->render(fn (ShiftException $e, Request $request) => $request->expectsJson() && ! $request->inertia() ? response()->json(['message' => $e->userMessage()], 422) : $said($e, $request));
        // A full plan is a message, not a crash, wherever it happens.
        $exceptions->dontReport(LimitReachedException::class);
        $exceptions->render(fn (LimitReachedException $e, Request $request) => $request->expectsJson() && ! $request->inertia()
            ? response()->json(['message' => $e->userMessage()], 422)
            : back()->withInput($request->except('password', 'password_confirmation'))->with('error', $e->userMessage()));
    })->create();
