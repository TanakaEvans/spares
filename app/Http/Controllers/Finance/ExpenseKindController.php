<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\GlAccount;
use App\Support\Books;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The kinds of expense a shop uses, without the chart of accounts. Each kind is one expense account. */
class ExpenseKindController extends Controller
{
    private function kinds()
    {
        return GlAccount::where('type', 'expense')->where('category', 'operating')->where('is_active', true)->where('allow_direct_posting', true)
            ->whereNotIn('account_code', [Books::DEPRECIATION, Books::TILL_DIFFERENCE, Books::EXCHANGE]); // depreciation and till differences are not something you pay
    }

    public function index(): Response
    {
        return Inertia::render('Finance/ExpenseKinds', ['kinds' => $this->kinds()->orderBy('account_code')->get()
            ->map(fn (GlAccount $a) => ['id' => $a->id, 'label' => $a->plain(), 'code' => $a->account_code, 'shown' => $a->show_in_expenses, 'vat' => $a->default_vat])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->check($request);
        DB::transaction(function () use ($data) {
            // The next free number of the 7000 range, where "Other" is.
            $code = max(7000, (int) GlAccount::whereRaw("account_code >= '7000' and account_code <= '7999'")->lockForUpdate()->max('account_code')) + 10;
            abort_if($code > 7999, 422, 'There is no room for more kinds of expense.');
            GlAccount::create(['account_code' => (string) $code, 'name' => $data['label'], 'type' => 'expense', 'category' => 'operating', 'is_control_account' => false, 'normal_balance' => 'debit',
                'allow_direct_posting' => true, 'is_active' => true, 'plain_name' => $data['label'], 'show_in_expenses' => true, 'default_vat' => $data['vat']]);
        });

        return back()->with('success', "{$data['label']} added.");
    }

    public function update(Request $request, GlAccount $kind): RedirectResponse
    {
        abort_unless($this->kinds()->whereKey($kind->id)->exists(), 404);
        $data = $this->check($request, $kind);
        $kind->update(['plain_name' => $data['label'], 'default_vat' => $data['vat'], 'show_in_expenses' => $request->boolean('shown', $kind->show_in_expenses)]);

        return back()->with('success', 'Saved.');
    }

    /** @return array{label:string,vat:bool} */
    private function check(Request $request, ?GlAccount $kind = null): array
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:60', function ($_, $value, $fail) use ($kind) {
            if ($this->kinds()->where('plain_name', $value)->when($kind, fn ($q) => $q->whereKeyNot($kind->id))->exists()) {
                $fail('There is already a kind with this name.');
            }
        }], 'vat' => ['boolean']], ['label.required' => 'Give it a name.']);

        return ['label' => trim($data['label']), 'vat' => (bool) ($data['vat'] ?? false)];
    }
}
