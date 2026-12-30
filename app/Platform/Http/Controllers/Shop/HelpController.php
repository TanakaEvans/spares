<?php

namespace App\Platform\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Platform\Models\Business;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\SupportVisit;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\PracticeService;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\SupportService;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** Asking SparesPro for help, and letting us in. */
class HelpController extends Controller
{
    /** Anybody in the shop may ask. */
    public function ask(Request $request): Response
    {
        return Inertia::render('MyBusiness/Help', [
            'screen' => $request->string('from')->limit(100, '')->toString(),
            'code' => $request->string('code')->limit(10, '')->toString(),
            'practice' => tenant()->practice_of ? null : ['made' => Business::where('practice_of', tenant()->getTenantKey())->where('is_copy', false)->exists()],
            'mine' => HelpRequest::where('business_id', tenant()->getTenantKey())->when(! $request->user()->hasRole('Superuser'), fn ($q) => $q->where('contact', $request->user()->email))
                ->latest('id')->limit(10)->get()->map(fn ($r) => $r->only('id', 'person', 'message', 'status', 'answer') + ['when' => $r->created_at->diffForHumans()]),
        ]);
    }

    public function send(Request $request, ProvisionBusiness $platform): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:4000'], 'screen' => ['nullable', 'string', 'max:100'], 'contact' => ['nullable', 'string', 'max:190']]);
        $business = tenant();
        HelpRequest::create(['business_id' => $business->getTenantKey(), 'person' => $request->user()->name, 'contact' => ($data['contact'] ?? '') ?: $request->user()->email, 'message' => $data['message'],
            'screen' => $data['screen'] ?? null, 'release' => $business->release, 'health' => $business->last_health]);
        $platform->alert("{$business->name} asks for help", $data['message']);

        return back()->with('success', 'Sent. We will answer as soon as we can.');
    }

    // ── Practice shop ────────────────────────────────────────────────────

    public function practice(Request $request, PracticeService $practice): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->boolean('fresh')) {
            abort_unless($request->user()->hasRole('Superuser'), 403);
            $practice->clear(tenant());
        }

        return Inertia::location($practice->open(tenant(), $request->user()));
    }

    public function enterPractice(string $token, PracticeService $practice): RedirectResponse
    {
        abort_unless($practice->enter($token), 404);

        return redirect()->route('dashboard');
    }

    // ── Let SparesPro help (owner only) ──────────────────────────────────

    public function support(PlatformRules $rules): Response
    {
        return Inertia::render('MyBusiness/Support', [
            'longest' => $rules->int('support_hours'),
            'visits' => SupportVisit::with('staff', 'visitor')->where('business_id', tenant()->getTenantKey())->latest('id')->limit(30)->get()->map(fn ($v) => [
                'id' => $v->id, 'status' => $v->status === 'allowed' && ! $v->isOpen() ? 'ended' : $v->status, 'open' => $v->isOpen(), 'reason' => $v->reason, 'asked_by' => $v->staff?->name, 'allowed_by' => $v->decided_by,
                'until' => $v->expires_at?->toIso8601String(), 'entered_by' => $v->entered_at ? $v->visitor?->name : null, 'entered_at' => $v->entered_at?->toIso8601String(), 'when' => $v->created_at->toDateString(),
            ]),
        ]);
    }

    public function allow(Request $request, SupportService $support, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['hours' => ['required', 'integer', 'min:1'], 'visit_id' => ['nullable', 'integer'], 'refuse' => ['boolean']]);
        $asked = isset($data['visit_id']) ? SupportVisit::where('business_id', tenant()->getTenantKey())->where('status', 'asked')->findOrFail($data['visit_id']) : null;
        Cache::forget('platform.asks');
        if ($asked && ($data['refuse'] ?? false)) {
            $support->refuse($asked, $request->user()->name);

            return back()->with('success', 'Refused. Nobody was let in.');
        }
        $visit = $support->allow(tenant(), $request->user()->name, (int) $data['hours'], $asked);
        $audit->record('support.allowed', null, null, ['until' => $visit->expires_at->toDateTimeString()], 'SparesPro may help', $request->user()->id);

        return back()->with('success', "SparesPro may come in for {$visit->hours} ".($visit->hours === 1 ? 'hour.' : 'hours.'));
    }

    public function stop(int $visit, SupportService $support): RedirectResponse
    {
        $support->end(SupportVisit::where('business_id', tenant()->getTenantKey())->findOrFail($visit));

        return back()->with('success', 'Nobody from SparesPro can come in any more.');
    }

    public function enter(string $token, SupportService $support): RedirectResponse
    {
        abort_unless($support->enter($token), 404);

        return redirect()->route('dashboard');
    }

    public function leave(Request $request, SupportService $support): RedirectResponse
    {
        $visit = SupportVisit::find($request->session()->get('support_visit'));
        abort_unless($visit && $visit->business_id === tenant()->getTenantKey(), 404);
        Auth::logout();
        $request->session()->invalidate();
        $support->end($visit);

        return redirect()->route('login');
    }
}
