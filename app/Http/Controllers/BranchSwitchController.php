<?php

namespace App\Http\Controllers;

use App\Services\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The branch switcher in the top bar. */
class BranchSwitchController extends Controller
{
    public function one(Request $request, BranchContext $branches): RedirectResponse
    {
        $branches->choose((int) $request->validate(['to' => ['required', 'integer']])['to']);

        return back();
    }

    public function company(Request $request, BranchContext $branches): RedirectResponse
    {
        $branches->chooseCompany((int) $request->validate(['to' => ['required', 'integer']])['to']);

        return back();
    }

    public function all(BranchContext $branches): RedirectResponse
    {
        $branches->choose(null);

        return back();
    }
}
