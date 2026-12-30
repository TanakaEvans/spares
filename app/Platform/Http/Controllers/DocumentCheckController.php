<?php

namespace App\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VerifyController;
use App\Platform\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Public document check: opens the named business only to check its own signature. */
class DocumentCheckController extends Controller
{
    public function show(Request $request, string $business): Response
    {
        $found = Business::query()->whereKey($business)->whereNotIn('status', ['creating', 'deleted'])->firstOrFail();

        return $found->within(fn () => response(app()->call([app(VerifyController::class), 'show'], ['request' => $request])->render()));
    }
}
