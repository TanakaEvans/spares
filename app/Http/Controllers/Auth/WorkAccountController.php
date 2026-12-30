<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Platform\Exceptions\RefusedException;
use App\Services\Safety\WorkAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sign in with Microsoft, Google or another account of work (10.17). */
class WorkAccountController extends Controller
{
    public function __construct(private readonly WorkAccounts $accounts) {}

    public function go(Request $request): RedirectResponse
    {
        abort_unless($account = $this->accounts->used(), 404);
        try {
            return redirect()->away($this->accounts->start($account, $request));
        } catch (RefusedException $e) {
            return redirect()->route('login')->with('error', $e->userMessage());
        }
    }

    public function back(Request $request, LoginController $login): RedirectResponse
    {
        abort_unless($account = $this->accounts->used(), 404);
        try {
            $user = $this->accounts->finish($account, $request);
        } catch (RefusedException $e) {
            return redirect()->route('login')->with('error', $e->userMessage());
        }

        return $login->withWorkAccount($request, $user);
    }
}
