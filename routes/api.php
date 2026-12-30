<?php

use App\Http\Controllers\Api\V1Controller as V1;
use App\Http\Middleware\ApiOnce;
use Illuminate\Support\Facades\Route;

/*
 * For other programs (docs/operations/api.md). No names here: a name is a permission of a person, and a key has
 * its own list (config/connections.php), given behind `key:`.
 */
Route::get('me', [V1::class, 'me'])->middleware('key');
Route::middleware('key:parts.read')->group(function () {
    Route::get('parts', [V1::class, 'parts']);
    Route::get('parts/{id}', [V1::class, 'part'])->whereNumber('id');
});
Route::get('stock', [V1::class, 'stock'])->middleware('key:stock.read');
Route::get('prices', [V1::class, 'prices'])->middleware('key:prices.read');
Route::put('prices', [V1::class, 'setPrices'])->middleware('key:prices.write');
Route::get('customers', [V1::class, 'customers'])->middleware('key:customers.read');
Route::get('customers/{id}', [V1::class, 'customer'])->whereNumber('id')->middleware('key:customers.read');
Route::post('customers', [V1::class, 'addCustomer'])->middleware(['key:customers.write', ApiOnce::class]);
Route::patch('customers/{id}', [V1::class, 'changeCustomer'])->whereNumber('id')->middleware('key:customers.write');
foreach (['orders' => 'order', 'invoices' => 'invoice'] as $many => $one) {
    Route::get($many, [V1::class, $many])->middleware("key:{$many}.read");
    Route::get("{$many}/{id}", [V1::class, $one])->whereNumber('id')->middleware("key:{$many}.read");
    Route::post($many, [V1::class, 'add'.ucfirst($one)])->middleware(["key:{$many}.write", ApiOnce::class]);
}
Route::get('payments', [V1::class, 'payments'])->middleware('key:payments.read');
Route::post('payments', [V1::class, 'addPayment'])->middleware(['key:payments.write', ApiOnce::class]);
