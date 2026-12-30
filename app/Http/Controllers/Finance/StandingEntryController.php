<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\GlAccount;
use App\Models\StandingEntry;
use App\Services\BranchContext;
use App\Services\Departments;
use App\Services\StandingEntries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Entries that repeat, costs paid ahead and bills still to come (7.14). */
class StandingEntryController extends Controller
{
    public function index(BranchContext $branches, StandingEntries $entries, Departments $departments): Response
    {
        return Inertia::render('Finance/StandingEntries', [
            'entries' => StandingEntry::seen()->with('branch:id,name', 'account', 'runs')->orderByDesc('is_active')->orderByDesc('id')->limit(300)->get()->map(fn (StandingEntry $e) => $e->only('id', 'kind', 'name', 'months', 'is_active') + [
                'amount' => (float) $e->amount, 'branch' => $e->branch->name, 'for' => $e->account?->plain(), 'first_month' => $e->first_month->toDateString(), 'done' => $e->runs->count(),
                'left' => $e->kind === 'ahead' && $e->is_active ? round((float) $e->amount - $entries->used($e), 2) : null, 'journal_id' => $e->runs->last()?->journal_id ?? $e->journal_id,
            ]),
            'kinds' => StandingEntry::KINDS, 'branches' => $branches->choices(), 'departments' => $departments->choices(),
            'costs' => GlAccount::active()->where('type', 'expense')->where('allow_direct_posting', true)->orderBy('account_code')->get()->map(fn ($a) => ['id' => $a->id, 'label' => $a->plain()]),
            'accounts' => GlAccount::active()->where('allow_direct_posting', true)->orderBy('account_code')->get(['account_code', 'name'])->map(fn ($a) => ['code' => $a->account_code, 'name' => $a->name]),
        ]);
    }

    public function store(Request $request, StandingEntries $entries): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(StandingEntry::KINDS))], 'name' => ['required', 'string', 'max:150'], 'branch_id' => ['required', 'exists:branches,id'],
            'department_id' => ['nullable', Rule::exists(Department::class, 'id')->where('branch_id', $request->integer('branch_id'))], 'account_id' => ['nullable', 'integer'], 'amount' => ['nullable', 'required_unless:kind,same', 'numeric', 'gt:0', 'max:9999999999'],
            'first_month' => ['required', 'date', 'after:-13 months', 'before:+13 months'], 'months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'lines' => ['nullable', 'array', 'max:40'], 'lines.*.account' => ['required', 'exists:gl_accounts,account_code'], 'lines.*.debit' => ['nullable', 'numeric', 'min:0'], 'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ], ['first_month.after' => 'This is too long ago.', 'first_month.before' => 'This is too far ahead.', 'amount.required_unless' => 'Enter the amount.']);
        try {
            $entry = $entries->add($data, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors([$e->field ?? 'form' => $e->userMessage()]);
        }

        return back()->with('success', "{$entry->name} saved.");
    }

    public function stop(Request $request, StandingEntry $entry, StandingEntries $entries): RedirectResponse
    {
        try {
            $entries->stop($entry, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('success', "{$entry->name} is stopped.");
    }
}
