<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CommsController extends Controller
{
    private array $keys = ['comms.email_from_name', 'comms.email_from_address', 'comms.sms_enabled', 'notifications.sms_monthly_cap'];

    public function index(SettingsService $s): Response
    {
        return Inertia::render('Admin/Comms/Index', ['settings' => $s->forScreen($this->keys)]);
    }

    public function update(Request $request, SettingsService $s): RedirectResponse
    {
        $s->save($request->validate(['values' => ['required', 'array']])['values'], null, $request->user()->id, $this->keys);

        return back()->with('success', 'Email and SMS settings saved.');
    }
}
