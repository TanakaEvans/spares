<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\GlAccount;
use App\Models\RepeatingBill;
use App\Models\Supplier;
use App\Services\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class RepeatingBillController extends Controller
{
    public function index(BranchContext $branches): Response
    {
        return Inertia::render('Finance/RepeatingBills', [
            'bills' => RepeatingBill::seen()->with('kind', 'supplier:id,name', 'branch:id,name')->orderByDesc('is_active')->orderBy('next_due')->get()
                ->map(fn (RepeatingBill $b) => $b->only('id', 'name', 'branch_id', 'gl_account_id', 'day_of_month', 'is_active') + ['kind' => $b->kind->plain(), 'supplier_id' => $b->supplier_id,
                    'payee' => $b->supplier?->name ?? $b->payee, 'branch' => $b->branch?->name, 'usual_amount' => (float) $b->usual_amount, 'next_due' => $b->next_due->toDateString(), 'days' => (int) today()->diffInDays($b->next_due, false)]),
            'kinds' => GlAccount::expenseKinds()->orderBy('id')->get()->map(fn ($a) => ['id' => $a->id, 'label' => $a->plain()]),
            'branches' => $branches->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->check($request);
        $day = (int) $data['day_of_month'];
        $first = today()->startOfMonth();
        $first = $first->copy()->day(min($day, $first->daysInMonth));
        $bill = new RepeatingBill($data + ['is_active' => true]);
        $bill->next_due = $first->lt(today()) ? $bill->dateAfter($first) : $first;
        $bill->save();

        return back()->with('success', "{$bill->name} added. The next one is on ".$bill->next_due->format('j F').'.');
    }

    public function update(Request $request, RepeatingBill $bill): RedirectResponse
    {
        if ($request->has('is_active')) {
            $bill->update(['is_active' => $request->boolean('is_active')]);
            while ($bill->is_active && $bill->next_due->lt(today()->startOfMonth())) {
                $bill->moveOn(); // it was off for a while
            }

            return back()->with('success', $bill->is_active ? "{$bill->name} is on again." : "{$bill->name} is stopped.");
        }
        $data = $this->check($request);
        $due = Carbon::parse($bill->next_due);
        $bill->update($data + ['next_due' => $due->day(min((int) $data['day_of_month'], $due->daysInMonth))]);

        return back()->with('success', 'Saved.');
    }

    /** Nothing to pay this month. */
    public function skip(RepeatingBill $bill): RedirectResponse
    {
        $bill->moveOn();

        return back()->with('success', "{$bill->name}: the next one is on ".$bill->next_due->format('j F').'.');
    }

    private function check(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'branch_id' => ['required', 'exists:branches,id'],
            'gl_account_id' => ['required', function ($_, $value, $fail) {
                if (! GlAccount::expenseKinds()->whereKey($value)->exists()) {
                    $fail('Choose what it is for.');
                }
            }],
            'payee' => ['nullable', 'string', 'max:150'], 'usual_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'day_of_month' => ['required', 'integer', 'min:1', 'max:31'],
        ]);

        return $data + ['supplier_id' => filled($data['payee'] ?? null) ? Supplier::where('name', $data['payee'])->value('id') : null];
    }
}
