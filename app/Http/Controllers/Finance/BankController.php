<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\ApprovalDeniedException;
use App\Exceptions\BankFileException;
use App\Exceptions\DomainException;
use App\Exceptions\ExpenseRefusedException;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BankLoad;
use App\Models\BankStatementLine;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\GlJournalLine;
use App\Models\Supplier;
use App\Services\BankFile;
use App\Services\BankService;
use App\Services\BranchContext;
use App\Services\CashPlaces;
use App\Services\Companies;
use App\Services\CsvImportService;
use App\Services\CurrencyService;
use App\Services\ExpenseService;
use App\Services\FeatureService;
use App\Services\PricingService;
use App\Support\Books;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Bank (docs/modules/07-finance-accounts/7.5-cash-bank-management.md). */
class BankController extends Controller
{
    private const WAITING_FILE = 'bank.file'; // chosen, but we do not know its columns yet

    public function __construct(private readonly BankService $bank, private readonly BankFile $files) {}

    public function index(Request $request, CashPlaces $places, BranchContext $branches, PricingService $pricing, CurrencyService $currency): Response
    {
        $accounts = BankAccount::with('glAccount')->where('is_active', true)->ofCompany($this->company($branches))->orderBy('id')->get();
        $account = $accounts->firstWhere('id', $request->integer('account_id')) ?? $accounts->first();
        $tab = in_array($request->query('tab'), ['waiting', 'done'], true) ? $request->query('tab') : 'open';
        $rows = $waiting = null;
        if ($account && $tab === 'waiting') {
            $waiting = $this->bank->waiting($account)->with('journal')->latest('id')->pages(25)->withQueryString()->through(fn (GlJournalLine $l) => $this->entry($l, $account));
        } elseif ($account) {
            $page = $account->statementLines()->where('reconciled', $tab === 'done')->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($x) => $x->where('description', 'like', "%{$s}%")->orWhere('amount', (float) $s ?: null)))
                ->with($tab === 'done' ? ['journalLines.journal'] : [])->orderBy('txn_date', $tab === 'done' ? 'desc' : 'asc')->orderBy('id')->pages(25)->withQueryString();
            $offers = $tab === 'open' ? $this->bank->offers($account, $page->getCollection()) : [];
            $rows = $page->through(fn (BankStatementLine $l) => ['id' => $l->id, 'date' => $l->txn_date->toDateString(), 'words' => $l->description, 'amount' => (float) $l->amount, 'how' => $l->done_how,
                'offer' => $offers[$l->id] ?? null, 'last_time' => $tab === 'open' && $l->amount < 0 ? $this->bank->lastTime($l) : null, 'fixed' => $account->reconciled_to && $l->txn_date->lte($account->reconciled_to),
                'with' => $tab === 'done' ? $l->journalLines->map(fn ($j) => ['id' => $j->journal_id, 'number' => $j->journal->journal_number, 'says' => $j->journal->description])->values() : null]);
        }
        $anywhere = $request->user()->mayUse(ExpenseService::ANYWHERE);
        $file = $request->session()->get(self::WAITING_FILE);

        return Inertia::render('Finance/Bank', [
            'accounts' => $accounts->map(fn (BankAccount $a) => ['id' => $a->id, 'name' => $a->name, 'bank_name' => $a->bank_name, 'account_number' => $a->account_number, 'gl_account_id' => $a->gl_account_id, 'in_books' => $a->glAccount?->plain(),
                'symbol' => $a->glAccount?->currency ? Currency::where('code', $a->glAccount->currency)->value('symbol') ?? $a->glAccount->currency : null, 'reconciled_to' => $a->reconciled_to?->toDateString(), 'todo' => $a->statementLines()->where('reconciled', false)->count()]),
            'accountId' => $account?->id, 'tab' => $tab, 'filters' => $request->only('search', 'tab', 'account_id'), 'lines' => $rows, 'waiting' => $waiting,
            'agreement' => $account?->glAccount ? $this->bank->agreement($account) : null,
            'lastLoad' => $account ? ($l = $account->loads()->latest('id')->first()) ? ['id' => $l->id, 'name' => $l->file_name, 'when' => $l->created_at->toIso8601String(), 'lines' => $l->lines, 'known' => $l->known, 'left_out' => $l->left_out, 'found' => $l->statementLines()->where('done_how', 'auto')->count()] : null : null,
            'places' => $places->banksHere()->map(fn ($a) => ['id' => $a->id, 'label' => $a->label])->push(['id' => $places->petty()->id, 'label' => $places->petty()->plain()])->values(),
            'booksAccounts' => GlAccount::where('is_active', true)->where('type', 'asset')->where(fn ($q) => $q->whereIn('account_code', [Books::BANK, Books::SAVINGS])->orWhereNotNull('currency')->orWhereIn('id', $places->banksHere()->pluck('id')))
                ->orderBy('account_code')->get()->reject(fn ($a) => $places->isTill($a))->map(fn ($a) => ['id' => $a->id, 'label' => $a->plain(), 'taken' => $accounts->firstWhere('gl_account_id', $a->id)?->id])->values(),
            'kinds' => $anywhere ? GlAccount::expenseKinds()->orderBy('id')->get()->map(fn ($k) => ['id' => $k->id, 'label' => $k->plain(), 'vat' => (bool) $k->default_vat])->values() : [],
            'suppliers' => $anywhere ? Supplier::active()->orderBy('name')->get(['id', 'name']) : [],
            'vatRate' => $pricing->vatRate(), 'branch' => $branches->current()->only('id', 'name'),
            'file' => $file && $account && $file['account'] === $account->id ? ['name' => $file['name'], 'rows' => $file['sample'], 'guess' => $file['guess']] : null,
            'mayImport' => app(FeatureService::class)->enabled('money.bank_import'),
            'columns' => BankFile::COLUMNS, 'dates' => BankFile::DATES,
        ]);
    }

    public function store(Request $request, CurrencyService $currency): RedirectResponse
    {
        $data = $this->account($request);
        $account = BankAccount::create($data + ['is_active' => true, 'company_id' => app(Companies::class)->many() ? $this->company(app(BranchContext::class)) : null, 'currency' => GlAccount::find($data['gl_account_id'])->currency ?? $currency->base()->code]);

        return redirect()->route('finance.bank.index', ['account_id' => $account->id])->with('success', "{$account->name} is added.");
    }

    public function update(Request $request, BankAccount $bankAccount): RedirectResponse
    {
        $data = $this->account($request, $bankAccount);
        if ($bankAccount->gl_account_id && (int) $data['gl_account_id'] !== $bankAccount->gl_account_id && $bankAccount->statementLines()->where('reconciled', true)->exists()) {
            return back()->withErrors(['gl_account_id' => 'Lines were matched with the other one already.']);
        }
        $bankAccount->update($data);

        return back()->with('success', 'Saved.');
    }

    /** With several companies: the one of the branch on the screen. */
    private function company(BranchContext $branches): ?int
    {
        return app(Companies::class)->many() ? app(Companies::class)->idOf($branches->current()) : null;
    }

    private function account(Request $request, ?BankAccount $account = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'], 'bank_name' => ['nullable', 'string', 'max:120'], 'account_number' => ['nullable', 'string', 'max:40'],
            'gl_account_id' => ['required', Rule::exists('gl_accounts', 'id')->where('type', 'asset'), Rule::unique('bank_accounts', 'gl_account_id')->ignore($account?->id)],
        ], ['gl_account_id.required' => 'Choose which account in the books it is.', 'gl_account_id.unique' => 'Another bank account has this one already.']);
    }

    public function addLine(Request $request, BankAccount $bankAccount): RedirectResponse
    {
        $data = $request->validate(['txn_date' => ['required', 'date', 'before_or_equal:today'], 'description' => ['required', 'string', 'max:200'], 'amount' => ['required', 'numeric', 'not_in:0']], ['amount.not_in' => 'Enter the amount.']);

        return $this->try(function () use ($bankAccount, $data, $request) {
            $line = $this->bank->type($bankAccount, $data['txn_date'], $data['description'], round((float) $data['amount'], 2), $request->user());

            return $line->reconciled ? 'Saved, and found in the books.' : 'Saved.';
        });
    }

    public function balance(Request $request, BankAccount $bankAccount): RedirectResponse
    {
        $data = $request->validate(['balance' => ['required', 'numeric'], 'on' => ['required', 'date', 'before_or_equal:today']]);

        return $this->try(function () use ($bankAccount, $data) {
            $this->bank->says($bankAccount, round((float) $data['balance'], 2), $data['on']);

            return 'Saved.';
        });
    }

    public function import(Request $request, BankAccount $bankAccount, CsvImportService $sheets): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'extensions:csv,txt,ofx,qfx,xlsx,xls']], ['file.required' => 'Choose the file.', 'file.extensions' => 'Choose an OFX, CSV or Excel file.', 'file.max' => 'This file is too large. Ask the bank for a shorter time.']);
        $file = $request->file('file');
        if (! $bankAccount->gl_account_id) {
            return back()->withErrors(['file' => 'Say first which account in the books this bank account is.']);
        }

        return $this->try(function () use ($file, $bankAccount, $sheets, $request) {
            $hash = hash_file('sha256', $file->getRealPath());
            $name = $file->getClientOriginalName();
            if (in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'xls'], true)) {
                $path = storage_path('app/private/'.$sheets->storeUpload($file));
                $text = file_get_contents($path);
                unlink($path);
            } else {
                $text = $this->files->utf8($file->get());
            }
            if ($this->files->isOfx($text)) {
                return $this->loaded($this->bank->load($bankAccount, $this->files->ofx($text), $name, $hash, $request->user()));
            }
            $rows = $this->files->rows($text);
            if (count($rows) < 1 || max(array_map('count', $rows)) < 2) {
                throw new BankFileException('This does not look like a bank statement. Choose CSV or OFX when you download it from the bank.');
            }
            $map = $bankAccount->csv_map;
            if ($map && $map['signature'] === $this->files->signature($rows)) {
                return $this->loaded($this->bank->load($bankAccount, $this->files->sheet($rows, $map), $name, $hash, $request->user()));
            }
            $keep = 'imports/bank/'.Str::random(40);
            Storage::disk('local')->put($keep, $text);
            $this->forget($request);
            $at = $this->files->heading($rows) ?? 0;
            $request->session()->put(self::WAITING_FILE, ['account' => $bankAccount->id, 'path' => $keep, 'hash' => $hash, 'name' => $name, 'guess' => $this->files->guess($rows), 'sample' => array_map(fn ($r) => array_map(fn ($c) => mb_substr($c, 0, 60), $r), array_slice($rows, $at, 9))]);

            return null;
        });
    }

    public function columns(Request $request, BankAccount $bankAccount): RedirectResponse
    {
        $data = $request->validate(['columns' => ['required', 'array', 'max:60'], 'columns.*' => ['nullable', Rule::in(array_keys(BankFile::COLUMNS))], 'dates' => ['required', Rule::in(array_keys(BankFile::DATES))]]);
        $file = $request->session()->get(self::WAITING_FILE);
        if (! $file || $file['account'] !== $bankAccount->id || ! Storage::disk('local')->exists($file['path'])) {
            return back()->withErrors(['file' => 'Choose the file again.']);
        }

        return $this->try(function () use ($file, $data, $bankAccount, $request) {
            $rows = $this->files->rows(Storage::disk('local')->get($file['path']));
            $map = ['columns' => array_values($data['columns']), 'dates' => $data['dates'], 'signature' => $this->files->signature($rows)];
            $load = $this->bank->load($bankAccount, $this->files->sheet($rows, $map), $file['name'], $file['hash'], $request->user());
            $bankAccount->refresh()->update(['csv_map' => $map]);
            $this->forget($request);

            return $this->loaded($load);
        });
    }

    public function cancelFile(Request $request): RedirectResponse
    {
        $this->forget($request);

        return back();
    }

    private function forget(Request $request): void
    {
        if ($old = $request->session()->pull(self::WAITING_FILE)) {
            Storage::disk('local')->delete($old['path']);
        }
    }

    private function loaded(BankLoad $load): string
    {
        $found = $load->statementLines()->where('reconciled', true)->count();

        return "{$load->lines} lines read, {$found} found in the books.".($load->known ? " {$load->known} were here already." : '').($load->left_out ? " {$load->left_out} had no date or amount and were left out." : '');
    }

    public function takeBack(BankLoad $load): RedirectResponse
    {
        return $this->try(function () use ($load) {
            $this->bank->takeBack($load);

            return 'The file is taken back.';
        });
    }

    /** Entries in the books that a line could be. */
    public function search(Request $request, BankStatementLine $line): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $account = $line->bankAccount;
        $found = $this->bank->inBooks($account)->with('journal')->where((float) $line->amount > 0 ? 'debit' : 'credit', '>', 0)
            ->when($q !== '', fn ($x) => $x->where(fn ($y) => $y->whereHas('journal', fn ($j) => $j->where('description', 'like', "%{$q}%")->orWhere('reference', 'like', "%{$q}%"))->orWhere('debit', (float) $q ?: null)->orWhere('credit', (float) $q ?: null)))
            ->when($q === '', fn ($x) => $x->whereHas('journal', fn ($j) => $j->fromDay('journal_date', $line->txn_date->copy()->subDays(31))->untilDay('journal_date', $line->txn_date->copy()->addDays(31))))
            ->latest('id')->limit(100)->get();

        return response()->json(['entries' => $found->map(fn ($l) => $this->entry($l, $account))->sortBy(fn ($e) => abs(strtotime($e['date']) - $line->txn_date->timestamp))->values()]);
    }

    private function entry(GlJournalLine $l, BankAccount $account): array
    {
        return ['id' => $l->id, 'journal_id' => $l->journal_id, 'number' => $l->journal->journal_number, 'date' => $l->journal->journal_date->toDateString(), 'says' => $l->journal->description, 'amount' => $this->bank->worth($l, $account)];
    }

    public function match(Request $request, BankStatementLine $line): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer'], 'rest_is_cost' => ['boolean']], ['ids.required' => 'Choose what it is.']);

        return $this->try(function () use ($line, $data, $request) {
            $this->bank->match($line, $data['ids'], $request->user(), (bool) ($data['rest_is_cost'] ?? false));

            return 'Matched.';
        });
    }

    public function unmatch(BankStatementLine $line): RedirectResponse
    {
        return $this->try(function () use ($line) {
            $this->bank->unmatch($line);

            return 'This line is open again.'.($line->done_how === 'written' ? ' What was written down for it is still in the books.' : '');
        });
    }

    public function writeDown(Request $request, BankStatementLine $line, BranchContext $branches): RedirectResponse
    {
        $data = $request->validate([
            'what' => ['required', 'in:customer,supplier,expense,takings,owner,own,other'],
            'customer_id' => ['required_if:what,customer', 'nullable', 'exists:customers,id'], 'supplier_id' => ['required_if:what,supplier', 'nullable', 'exists:suppliers,id'], 'place_id' => ['required_if:what,own', 'nullable', 'integer'],
            'gl_account_id' => ['required_if:what,expense', 'nullable', 'integer'], 'vat_amount' => ['nullable', 'numeric', 'min:0'], 'payee' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:1000'],
            'slip' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'], 'approver_username' => ['nullable', 'string', 'max:150'], 'approver_password' => ['nullable', 'string', 'max:255'],
        ], ['what.required' => 'Say what it was.', 'customer_id.required_if' => 'Choose the customer.', 'supplier_id.required_if' => 'Choose the supplier.', 'place_id.required_if' => 'Choose the other account.', 'gl_account_id.required_if' => 'Choose what it was for.']);
        abort_unless(in_array($data['what'], ['customer', 'takings', 'other'], true) || $request->user()->mayUse(ExpenseService::ANYWHERE), 403);

        return $this->try(function () use ($line, $data, $request, $branches) {
            $this->bank->writeDown($line, $data['what'], collect($data)->except('what', 'slip')->all(), $request->user(), $branches->current()->id, $request->file('slip'));

            return 'Written in the books, and matched.';
        });
    }

    public function finish(Request $request, BankAccount $bankAccount): RedirectResponse
    {
        return $this->try(function () use ($bankAccount, $request) {
            $this->bank->finish($bankAccount, $request->user());

            return 'Done. The bank and your books agree up to '.$bankAccount->refresh()->reconciled_to->format('j M Y').'.';
        });
    }

    /** @param callable(): ?string $do says what was done */
    private function try(callable $do): RedirectResponse
    {
        try {
            $said = $do();
        } catch (BankFileException|ExpenseRefusedException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        } catch (ApprovalDeniedException $e) {
            return back()->withErrors(['approver' => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors(['bank' => $e->userMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['bank' => $e->getMessage()]);
        }

        return $said === null ? back() : back()->with('success', $said);
    }
}
