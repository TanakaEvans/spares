<?php

namespace App\Http\Controllers\MyBusiness;

use App\Exceptions\LicenceRefusedException;
use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\LicenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The licence of a shop that runs SparesPro on its own PC. */
class LicenceController extends Controller
{
    public function show(LicenceService $licences): Response
    {
        abort_if(tenant() || ! $licences->used(), 404);
        $licence = $licences->read();

        return Inertia::render('MyBusiness/Licence', ['licence' => $licence ? ['business' => $licence['business'], 'plan' => $licence['plan'], 'until' => $licence['until'], 'status' => $licences->state()['status']] : null]);
    }

    public function store(Request $request, LicenceService $licences, AuditLogService $audit): RedirectResponse
    {
        abort_if(tenant() || ! $licences->used(), 404);
        $request->validate(['file' => ['required', 'file', 'max:20']]);
        try {
            $licence = $licences->install((string) $request->file('file')->get());
        } catch (LicenceRefusedException $e) {
            return back()->withErrors(['file' => $e->userMessage()]);
        }
        $audit->record('licence.loaded', null, null, ['until' => $licence['until'], 'plan' => $licence['plan']], $licence['business'], $request->user()->id);

        return back()->with('success', "Thank you. The licence is good until {$licence['until']}.");
    }
}
