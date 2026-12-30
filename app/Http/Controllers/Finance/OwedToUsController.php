<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Background;
use App\Services\BranchContext;
use App\Services\OwedToUsService;
use App\Services\PromiseService;
use App\Services\ReminderService;
use App\Support\ListExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class OwedToUsController extends Controller
{
    private function filtered(Request $request, Collection $rows): Collection
    {
        $search = mb_strtolower(trim((string) $request->query('search')));
        $quiet = today()->subDays(14)->toDateString();

        return $rows->when($search !== '', fn ($r) => $r->filter(fn ($c) => str_contains(mb_strtolower("{$c['name']} {$c['customer_number']} {$c['phone']}"), $search)))
            ->filter(fn ($c) => match ($request->query('show')) {
                'late' => $c['late'] > 0,
                'over' => $c['over_limit'],
                'promised' => ($c['promise']['status'] ?? null) === 'open',
                'broken' => in_array($c['promise']['status'] ?? null, ['broken', 'part_kept'], true),
                'quiet' => $c['last_contact'] === null || $c['last_contact'] < $quiet,
                default => true,
            })->values();
    }

    public function index(Request $request, OwedToUsService $owed, BranchContext $branches): Response
    {
        $rows = $owed->rows($branches->seen());
        $shown = $this->filtered($request, $rows);
        $page = max(1, $request->integer('page', 1));

        return Inertia::render('Finance/OwedToUs', [
            'customers' => new LengthAwarePaginator($shown->forPage($page, 25)->values(), $shown->count(), 25, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'totals' => collect(['total', 'late', 'current', 'b30', 'b60', 'b90', 'b90plus'])->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)]),
            'filters' => $request->only('search', 'show'),
            'leftOut' => $request->session()->get('statements_left'),
        ]);
    }

    public function export(Request $request, OwedToUsService $owed, BranchContext $branches): HttpResponse
    {
        return ListExport::respond($request, 'who-owes-us', 'Who owes us', ['Customer', 'Phone', 'Not late', '1-30 days', '31-60', '61-90', 'Over 90', 'Total', 'Last paid'],
            $this->filtered($request, $owed->rows($branches->seen()))->map(fn ($c) => [$c['name'], $c['phone'], ...array_map(fn ($k) => number_format($c[$k], 2, '.', ''), ['current', 'b30', 'b60', 'b90', 'b90plus', 'total']), $c['last_paid'] ?? '—']));
    }

    public function reminder(Customer $customer, ReminderService $reminders): JsonResponse
    {
        $texts = $reminders->texts($customer);

        return response()->json(['tones' => collect(ReminderService::TONES)->map(fn ($label, $tone) => ['key' => $tone, 'label' => $label, 'text' => $texts[$tone]])->values(), 'email' => $customer->email, 'phone' => $customer->phone]);
    }

    /** Writes the reminder down; answers with the WhatsApp link to open. */
    public function remind(Request $request, Customer $customer, ReminderService $reminders): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', 'in:whatsapp,copy,email'], 'tone' => ['required', 'in:'.implode(',', array_keys(ReminderService::TONES))], 'text' => ['required', 'string', 'max:2000']]);
        if ($data['channel'] === 'email' && ! $customer->email) {
            return response()->json(['message' => 'This customer has no email address.'], 422);
        }
        $link = $data['channel'] === 'whatsapp' ? $reminders->whatsapp($customer->phone, $data['text']) : null;
        if ($data['channel'] === 'whatsapp' && ! $link) {
            return response()->json(['message' => 'This customer has no cell number that works with WhatsApp.'], 422);
        }
        $reminders->sent($customer, $data['channel'], $data['tone'], $data['text'], $request->user());

        return response()->json(['link' => $link]);
    }

    public function promise(Request $request, Customer $customer, PromiseService $promises): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'promised_for' => ['required', 'date', 'after_or_equal:today'], 'note' => ['nullable', 'string', 'max:200']],
            ['promised_for.after_or_equal' => 'Choose today or a later day.']);
        $promises->record($customer, (float) $data['amount'], $data['promised_for'], $request->user(), $data['note'] ?? null);

        return back()->with('success', 'The promise is written down.');
    }

    public function statements(Request $request, ReminderService $reminders, BranchContext $branches): RedirectResponse
    {
        if ($later = app(Background::class)->later($request, 'Statements')) {
            return $later;
        }
        $done = $reminders->statementsToAll($request->user(), $branches->seen());

        return back()->with('success', $done['sent'] === 1 ? 'One statement is on its way.' : "{$done['sent']} statements are on their way.")->with('statements_left', $done['others']);
    }
}
