<?php

namespace App\Http\Controllers\MyBusiness;

use App\Http\Controllers\Controller;
use App\Services\SetupSteps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SetupController extends Controller
{
    public function show(SetupSteps $steps): Response
    {
        return Inertia::render('MyBusiness/Setup', ['steps' => $steps->all()]);
    }

    public function later(Request $request, SetupSteps $steps): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:20'], 'later' => ['required', 'boolean']]);
        $steps->later($data['key'], (bool) $data['later']);

        return back();
    }
}
