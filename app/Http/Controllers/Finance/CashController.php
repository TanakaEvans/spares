<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\DomainException;
use App\Exceptions\ExpenseRefusedException;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Currency;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Services\BranchContext;
use App\Services\CashMovementService;
use App\Services\CashPlaces;
use App\Services\CurrencyService;
use App\Services\ForeignMoneyService;
use App\Services\GlPostingService;
use App\Services\SettingsService;
use App\Services\TillShiftService;
use App\Support\Books;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Till, petty cash, takings to the bank and the owner's money. */
class CashController extends Controller
{
    public function __construct(private readonly CashMovementService $moves, private readonly CashPlaces $cash, private readonly BranchContext $branches) {}

    public function takings(Request $request, SettingsService $settings): Response
    {
        $branch = $this->branch($request);
        $till = $this->cash->inTill($branch->id);
        $float = (float) $settings->get('money.till_float', $branch);

        return Inertia::render('Finance/Takings', $this->page($branch, ['bank_takings', 'till_count', 'exchange']) + ['till' => $till, 'float' => $float, 'suggest' => max(0, round($till - $float, 2)), 'banks' => $this->banks(), 'foreign' => $this->cash->inForeign($branch->id), 'tillId' => $this->cash->till()->id,
            'drawers' => app(TillShiftService::class)->used($branch->id) ? app(TillShiftService::class)->inDrawers($branch->id) : null]);
    }

    public function bankTakings(Request $request): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'exists:branches,id'], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'bank_id' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:100']]);

        return $this->do(fn () => $this->moves->bankTakings($data['branch_id'], (float) $data['amount'], $data['bank_id'], $request->user(), $data['reference'] ?? null), 'Saved. The money is now in the bank.');
    }

    public function countTill(Request $request, ForeignMoneyService $foreign): RedirectResponse
    {
        if (! $request->filled('account_id')) {
            return $this->count($request, 'till');
        }
        $data = $request->validate(['account_id' => ['required', 'integer'], 'branch_id' => ['required', 'exists:branches,id'], 'counted' => ['required', 'numeric', 'min:0', 'max:9999999999'], 'note' => ['nullable', 'string', 'max:200']], ['counted.required' => 'Enter how much you counted.']);
        $till = $this->cash->foreign()->first(fn ($a) => $a->id === (int) $data['account_id'] && $this->cash->isTill($a));
        abort_unless($till !== null, 404);

        return $this->do(fn () => $foreign->count($till, $data['branch_id'], (float) $data['counted'], $request->user(), $data['note'] ?? null), fn (CashMovement $m) => $this->counted($m));
    }

    /** ZiG to the bank, or changed for US dollars. */
    public function moveForeign(Request $request, ForeignMoneyService $foreign): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'exists:branches,id'], 'from_id' => ['required', 'integer'], 'to_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'got' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'], 'reference' => ['nullable', 'string', 'max:100']], ['to_id.required' => 'Choose where the money goes.']);
        $places = GlAccount::whereIn('id', [...$this->cash->foreign()->pluck('id'), ...$this->cash->ids()])->get()->keyBy('id');
        abort_unless($places->has($data['from_id']) && $places->has($data['to_id']), 404);

        return $this->do(fn () => $foreign->move($places[$data['from_id']], $places[$data['to_id']], $data['branch_id'], (float) $data['amount'], isset($data['got']) ? (float) $data['got'] : null, $request->user(), $data['reference'] ?? null), 'Saved.');
    }

    public function petty(Request $request): Response
    {
        $branch = $this->branch($request);
        $petty = $this->cash->petty()->id;

        return Inertia::render('Finance/PettyCash', $this->page($branch, ['petty_topup', 'petty_count']) + [
            'balance' => $this->cash->inPetty($branch->id),
            'places' => [['id' => $this->cash->till()->id, 'label' => 'Till'], ...$this->banks()],
            'spent' => Expense::where('branch_id', $branch->id)->where('paid_account_id', $petty)->where('status', 'paid')->with('kind')->latest('expense_date')->latest('id')->limit(15)->get()
                ->map(fn (Expense $e) => ['id' => $e->id, 'number' => $e->expense_number, 'date' => $e->expense_date->toDateString(), 'kind' => $e->kind->plain(), 'payee' => $e->paidTo(), 'total' => (float) $e->total]),
        ]);
    }

    public function topUp(Request $request): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'exists:branches,id'], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'place_id' => ['required', 'integer']]);

        return $this->do(fn () => $this->moves->topUpPetty($data['branch_id'], (float) $data['amount'], $data['place_id'], $request->user()), 'Petty cash topped up.');
    }

    public function countPetty(Request $request): RedirectResponse
    {
        return $this->count($request, 'petty');
    }

    public function owner(Request $request, GlPostingService $gl): Response
    {
        $branch = $this->branch($request);

        return Inertia::render('Finance/OwnerMoney', $this->page($branch, ['owner_out', 'owner_repaid', 'owner_in', 'opening']) + [
            'places' => [['id' => $this->cash->till()->id, 'label' => 'Till'], ['id' => $this->cash->petty()->id, 'label' => 'Petty cash'], ...$this->banks()],
            'taken' => round($gl->accountBalance(Books::OWNER_TAKEN), 2), 'owed' => round($gl->accountBalance(Books::OWNER_LOAN), 2),
        ]);
    }

    public function ownerStore(Request $request): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', 'in:owner_out,owner_repaid,owner_in,opening'], 'branch_id' => ['required', 'exists:branches,id'], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'place_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:200']]);

        return $this->do(fn () => $this->moves->owner($data['type'], $data['branch_id'], (float) $data['amount'], $data['place_id'], $request->user(), $data['note'] ?? null), CashMovementService::TYPES[$data['type']].': saved.');
    }

    public function cancel(Request $request, CashMovement $movement): RedirectResponse
    {
        return $this->do(fn () => $this->moves->cancel($movement, $request->user()), 'Cancelled.');
    }

    private function count(Request $request, string $place): RedirectResponse
    {
        $data = $request->validate(['branch_id' => ['required', 'exists:branches,id'], 'counted' => ['required', 'numeric', 'min:0', 'max:9999999999'], 'note' => ['nullable', 'string', 'max:200']], ['counted.required' => 'Enter how much you counted.']);

        return $this->do(fn () => $this->moves->count($place, $data['branch_id'], (float) $data['counted'], $request->user(), $data['note'] ?? null), fn (CashMovement $m) => $this->counted($m));
    }

    private function counted(CashMovement $m): string
    {
        $over = round((float) $m->counted - (float) $m->expected, 2);
        $by = app(CurrencyService::class)->say(abs($over), $this->symbol($m->currency));

        return $over == 0 ? 'Counted: it is exactly right.' : ($over > 0 ? "Counted: {$by} too much." : "Counted: {$by} short.");
    }

    private function symbol(?string $code): ?string
    {
        return $code ? Currency::where('code', $code)->value('symbol') : null;
    }

    private function do(Closure $work, string|Closure $say): RedirectResponse
    {
        try {
            $done = $work();
        } catch (ExpenseRefusedException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors(['amount' => $e->userMessage()])->with('error', $e->userMessage());
        }

        return back()->with('success', $say instanceof Closure ? $say($done) : $say);
    }

    private function branch(Request $request): Branch
    {
        return $request->integer('branch_id') ? Branch::findOrFail($request->integer('branch_id')) : $this->branches->current();
    }

    private function banks(): array
    {
        return $this->cash->banksHere()->map(fn ($a) => ['id' => $a->id, 'label' => $a->label])->values()->all();
    }

    private function page(Branch $branch, array $types): array
    {
        return ['branch' => $branch->only('id', 'name'), 'branches' => $this->branches->choices(),
            'moves' => CashMovement::where('branch_id', $branch->id)->whereIn('type', $types)->with('from', 'to', 'createdBy:id,name')->latest('id')->limit(20)->get()
                ->map(fn (CashMovement $m) => ['id' => $m->id, 'what' => CashMovementService::TYPES[$m->type], 'when' => $m->created_at->toDateTimeString(), 'from' => $m->from?->plain(), 'to' => $m->to?->plain(), 'amount' => (float) ($m->amount_fc ?? $m->amount), 'symbol' => $this->symbol($m->currency),
                    'counted' => $m->counted === null ? null : (float) $m->counted, 'expected' => $m->expected === null ? null : (float) $m->expected, 'reference' => $m->reference, 'note' => $m->note, 'by' => $m->createdBy?->name, 'cancelled' => $m->cancelled_at !== null])];
    }
}
