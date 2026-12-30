<?php

namespace App\Services;

use App\Exceptions\BankFileException;
use App\Models\BankAccount;
use App\Models\BankLoad;
use App\Models\BankStatementLine;
use App\Models\CashMovement;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\GlJournalLine;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Books;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The statement of the bank beside our books (docs/modules/07-finance-accounts/7.5-cash-bank-management.md). */
class BankService
{
    private const LONGEST = 60; // days between our books and the bank when the number of the document is there

    private const MACHINE_COST = 0.06; // a card machine never keeps more than this

    public function __construct(private readonly SettingsService $settings, private readonly GlPostingService $gl, private readonly CurrencyService $currency) {}

    // ── Lines from the bank ──────────────────────────────────────────────

    /** @param  array  $statement  from BankFile */
    public function load(BankAccount $account, array $statement, string $name, string $hash, User $by): BankLoad
    {
        $digits = fn (?string $s) => ltrim(preg_replace('/\D/', '', (string) $s), '0');
        [$theirs, $ours] = [$digits($statement['account']), $digits($account->account_number)];
        if ($theirs !== '' && $ours !== '' && ! str_ends_with($theirs, $ours) && ! str_ends_with($ours, $theirs)) {
            throw new BankFileException("This file is of account {$statement['account']}, not of {$account->name}.");
        }

        return DB::transaction(function () use ($account, $statement, $name, $hash, $by) {
            $account = BankAccount::lockForUpdate()->findOrFail($account->id);
            if ($before = BankLoad::where('bank_account_id', $account->id)->where('file_hash', $hash)->first()) {
                throw new BankFileException("This file was loaded already, on {$before->created_at->format('j M Y')}.");
            }
            $load = BankLoad::create(['bank_account_id' => $account->id, 'file_name' => mb_substr($name, 0, 200), 'file_hash' => $hash, 'left_out' => $statement['left_out'], 'user_id' => $by->id,
                'before' => $this->asIs($account)]);
            $times = $rows = [];
            foreach ($statement['lines'] as $l) {
                $same = $l['id'] ? "id|{$l['id']}|{$l['amount']}" : "{$l['date']}|{$l['amount']}|".mb_strtolower($l['words']);
                $times[$same] = ($times[$same] ?? 0) + 1; // the same coffee twice on one day is two lines
                $print = sha1("{$same}|{$times[$same]}");
                $rows[$print] = ['bank_account_id' => $account->id, 'load_id' => $load->id, 'fingerprint' => $print, 'txn_date' => $l['date'], 'description' => $l['words'], 'amount' => $l['amount'], 'reconciled' => false, 'created_at' => now(), 'updated_at' => now()];
            }
            $known = collect(array_keys($rows))->chunk(500)->flatMap(fn ($some) => BankStatementLine::where('bank_account_id', $account->id)->whereIn('fingerprint', $some)->pluck('fingerprint'))->flip();
            $new = array_diff_key($rows, $known->all());
            foreach (array_chunk($new, 300) as $some) {
                BankStatementLine::insert($some);
            }
            $load->update(['lines' => count($new), 'known' => count($rows) - count($new)]);
            $this->balances($account, collect($new), $statement);
            $this->findMatches($account);

            return $load;
        });
    }

    private function balances(BankAccount $account, Collection $new, array $statement): void
    {
        if ($new->isNotEmpty()) {
            $first = $new->min('txn_date');
            if ($account->opening_balance !== null && $account->starts_on && $first < $account->starts_on->toDateString()) {
                $account->opening_balance = round((float) $account->opening_balance - $new->where('txn_date', '<', $account->starts_on->toDateString())->sum('amount'), 2);
            }
            $account->starts_on = $account->starts_on ? min($account->starts_on->toDateString(), $first) : $first;
            if ($account->reconciled_to && $first <= $account->reconciled_to->toDateString()) { // older lines turned up: look again
                $account->reconciled_to = CarbonImmutable::parse($first)->subDay();
            }
        }
        $account->save();
        if ($statement['balance'] !== null && (! $account->statement_on || $account->statement_balance === null || $statement['on'] >= $account->statement_on->toDateString())) {
            $this->says($account, $statement['balance'], $statement['on']);
        }
    }

    /** What the bank says there was at the end of this day. */
    public function says(BankAccount $account, float $balance, string $on): void
    {
        $account->statement_balance = $balance;
        $account->statement_on = $on;
        if ($account->opening_balance === null) {
            $account->opening_balance = round($balance - (float) $account->statementLines()->untilDay('txn_date', $on)->sum('amount'), 2);
            $account->starts_on ??= CarbonImmutable::parse($on)->addDay();
        }
        $account->save();
    }

    public function type(BankAccount $account, string $date, string $words, float $amount, User $by): BankStatementLine
    {
        if ($account->reconciled_to && $date <= $account->reconciled_to->toDateString()) {
            throw new BankFileException('Everything up to '.$account->reconciled_to->format('j M Y').' is finished. Use a later day.', 'txn_date');
        }
        $line = $account->statementLines()->create(['txn_date' => $date, 'description' => $words, 'amount' => $amount, 'reconciled' => false]);
        if (! $account->starts_on || $date < $account->starts_on->toDateString()) {
            if ($account->starts_on && $account->opening_balance !== null) {
                $account->opening_balance = round((float) $account->opening_balance - $amount, 2);
            }
            $account->starts_on = $date;
            $account->save();
        }
        $this->findMatches($account);

        return $line->refresh();
    }

    public function takeBack(BankLoad $load): void
    {
        DB::transaction(function () use ($load) {
            $account = BankAccount::lockForUpdate()->findOrFail($load->bank_account_id);
            if ($account->loads()->max('id') !== $load->id) {
                throw new BankFileException('Take back the newest file first.');
            }
            if ($load->statementLines()->whereIn('done_how', ['hand', 'written'])->exists() || ($account->reconciled_to && $load->statementLines()->untilDay('txn_date', $account->reconciled_to)->exists())) {
                throw new BankFileException('Some of its lines were already worked on, so it stays.');
            }
            $before = $load->before;
            $load->statementLines()->delete();
            $load->delete();
            $account->update($before);
        });
    }

    private function asIs(BankAccount $a): array
    {
        return ['opening_balance' => $a->opening_balance, 'statement_balance' => $a->statement_balance, 'starts_on' => $a->starts_on?->toDateString(), 'statement_on' => $a->statement_on?->toDateString(), 'reconciled_to' => $a->reconciled_to?->toDateString()];
    }

    // ── The other side: our books ────────────────────────────────────────

    /** Ledger lines on this account that no statement line has yet. An entry that was undone is nothing, and so is its undoing. */
    public function inBooks(BankAccount $account): Builder
    {
        return GlJournalLine::query()->where('account_id', $account->gl_account_id)
            ->whereHas('journal', fn ($q) => $q->where('status', 'posted')->whereDoesntHave('reversalOf'))
            ->whereNotExists(fn ($q) => $q->from('bank_matches')->whereColumn('bank_matches.gl_journal_line_id', 'gl_journal_lines.id'));
    }

    /** In the money of the bank account. */
    public function worth(GlJournalLine $line, BankAccount $account): float
    {
        return round($account->glAccount->currency ? (float) $line->amount_fc : (float) $line->debit - (float) $line->credit, 2);
    }

    private function between(BankAccount $account, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->inBooks($account)->whereHas('journal', fn ($q) => $q->fromDay('journal_date', $from)->untilDay('journal_date', $to))
            ->with('journal:id,journal_number,journal_type,journal_date,description,reference,source_type,source_id')->get()
            ->map(fn (GlJournalLine $l) => ['id' => $l->id, 'amount' => $this->worth($l, $account), 'date' => $l->journal->journal_date->toDateString(), 'number' => $l->journal->journal_number, 'says' => $l->journal->description,
                'reference' => $l->journal->reference, 'type' => $l->journal->journal_type, 'words' => $l->description, 'source' => $l->journal->source_type, 'source_id' => $l->journal->source_id, 'journal_id' => $l->journal_id])
            ->filter(fn ($r) => $r['amount'] != 0.0)->values();
    }

    // ── Finding the matches ──────────────────────────────────────────────

    public function findMatches(BankAccount $account): int
    {
        if (! $account->gl_account_id) {
            return 0;
        }
        $open = $account->statementLines()->where('reconciled', false)->orderBy('txn_date')->orderBy('id')->limit(5000)->get();
        if ($open->isEmpty()) {
            return 0;
        }
        $books = $this->around($account, $open);
        $found = 0;
        // Sure things first, so a guess by amount never takes what belongs to a number.
        foreach (['number', 'amount', 'group'] as $by) {
            $byAmount = $books->groupBy(fn ($b) => (string) $b['amount']);
            $lines = $open->where('reconciled', false)->groupBy(fn ($l) => (string) (float) $l->amount);
            foreach ($open->where('reconciled', false) as $line) {
                $same = $byAmount->get((string) (float) $line->amount, collect())->filter(fn ($b) => $books->has($b['id']));
                $ids = match ($by) {
                    'number' => $this->one($same->filter(fn ($b) => $this->away($line, $b) <= self::LONGEST && $this->named($line, $b))),
                    'amount' => $this->onlyOne($line, $same, $lines->get((string) (float) $line->amount)),
                    'group' => $this->group($line, $books)['ids'] ?? null,
                };
                if ($ids) {
                    $this->join($line, $ids, 'auto', null);
                    $books->forget($ids);
                    $found++;
                }
            }
        }

        return $found;
    }

    /** What we could offer for lines that are not sure. @return array<int, array{ids:list<int>,says:string,date:string,short:float}> */
    public function offers(BankAccount $account, Collection $lines): array
    {
        if (! $account->gl_account_id || $lines->isEmpty()) {
            return [];
        }
        $books = $this->around($account, $lines);
        $out = [];
        foreach ($lines as $line) {
            $near = $books->filter(fn ($b) => abs($b['amount'] - (float) $line->amount) < 0.005 && $this->away($line, $b) <= max($this->days() * 2, 10));
            $best = $near->sortBy(fn ($b) => $this->away($line, $b) - ($this->named($line, $b) ? 1000 : 0))->first();
            if ($best) {
                $out[$line->id] = ['ids' => [$best['id']], 'says' => $best['says'], 'date' => $best['date'], 'short' => 0.0];
            } elseif ($group = $this->group($line, $books, true)) {
                $out[$line->id] = $group;
            }
        }

        return $out;
    }

    private function days(): int
    {
        return (int) $this->settings->get('money.bank_match_days');
    }

    private function around(BankAccount $account, Collection $lines): Collection
    {
        return $this->between($account, CarbonImmutable::parse($lines->min('txn_date'))->subDays(self::LONGEST), CarbonImmutable::parse($lines->max('txn_date'))->addDays(self::LONGEST))->keyBy('id');
    }

    private function away(BankStatementLine $line, array $book): int
    {
        return (int) abs($line->txn_date->startOfDay()->diffInDays(CarbonImmutable::parse($book['date'])));
    }

    /** Is the number of the document, or what somebody wrote as its reference, in the words of the bank? */
    private function named(BankStatementLine $line, array $book): bool
    {
        $plain = fn (string $s) => preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
        $bank = $plain($line->description);
        preg_match_all('/[A-Z]{2,}[-\/ ]?\d[\d\-\/]*\d/i', $book['says'], $m);
        foreach ([...$m[0], (string) $book['reference'], ...$this->references($book)] as $number) {
            $number = $plain($number);
            if (strlen($number) >= 5 && preg_match('/\d{3}/', $number) && str_contains($bank, $number)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> what was typed as reference on the document behind it */
    private function references(array $book): array
    {
        if (! in_array($book['source'], [CustomerReceipt::class, SupplierPayment::class, Expense::class, CashMovement::class], true)) {
            return [];
        }
        $this->typed[$book['source']][$book['source_id']] ??= (string) $book['source']::whereKey($book['source_id'])->value('reference');

        return [$this->typed[$book['source']][$book['source_id']]];
    }

    /** @var array<class-string, array<int, string>> only while one file is matched */
    private array $typed = [];

    private function one(Collection $found): ?array
    {
        return $found->count() === 1 ? [$found->first()['id']] : null;
    }

    private function onlyOne(BankStatementLine $line, Collection $same, Collection $rivals): ?array
    {
        $near = $same->filter(fn ($b) => $this->away($line, $b) <= $this->days());
        if ($near->count() !== 1) {
            return null;
        }
        $book = $near->first();

        return $rivals->where('reconciled', false)->filter(fn ($r) => $this->away($r, $book) <= $this->days())->count() === 1 ? [$book['id']] : null;
    }

    /** A payment run, or the card takings of one day, that are one line at the bank. `$short`: a little may be missing, the cost of the card machine. */
    private function group(BankStatementLine $line, Collection $books, bool $short = false): ?array
    {
        $amount = (float) $line->amount;
        $near = $books->filter(fn ($b) => $this->away($line, $b) <= $this->days() && ($b['amount'] > 0) === ($amount > 0));
        $runs = $amount < 0 ? SupplierPayment::whereIn('id', $near->where('source', SupplierPayment::class)->pluck('source_id'))->whereNotNull('batch_ref')->pluck('batch_ref', 'id') : collect();
        $sets = $near->groupBy(fn ($b) => match (true) {
            $b['source'] === SupplierPayment::class && isset($runs[$b['source_id']]) => "run {$runs[$b['source_id']]}",
            $b['type'] === 'sales' && $amount > 0 => "sales {$b['date']}",
            default => '',
        });
        $best = null;
        foreach ($sets as $key => $set) {
            $sum = round($set->sum('amount'), 2);
            $gap = round($sum - $amount, 2);
            $fits = $gap == 0.0 ? $set->count() > 1 || $short : ($short && $amount > 0 && $gap > 0 && $gap <= $sum * self::MACHINE_COST && str_starts_with($key, 'sales'));
            if ($key === '' || ! $fits || ($best && $best['short'] <= $gap)) {
                continue;
            }
            $best = ['ids' => $set->pluck('id')->values()->all(), 'date' => $set->first()['date'], 'short' => $gap,
                'says' => str_starts_with($key, 'run') ? 'Payment '.$key.', '.$set->count().' suppliers' : ($set->count() === 1 ? $set->first()['says'] : 'Card sales of '.CarbonImmutable::parse($set->first()['date'])->format('j M').', '.$set->count().' slips')];
        }

        return $best;
    }

    // ── What a person decides ────────────────────────────────────────────

    /** @param list<int> $ids ledger lines. `$rest`: what is missing at the bank was their cost. */
    public function match(BankStatementLine $line, array $ids, User $by, bool $rest = false): void
    {
        DB::transaction(function () use ($line, $ids, $by, $rest) {
            $line = $this->open($line);
            $account = $line->bankAccount;
            $found = $this->inBooks($account)->whereIn('id', $ids)->lockForUpdate()->get();
            if ($found->isEmpty() || $found->count() !== count(array_unique($ids))) {
                throw new BankFileException('One of these was used for another line in the meantime. Look again.', 'match');
            }
            $gap = round($found->sum(fn ($l) => $this->worth($l, $account)) - (float) $line->amount, 2);
            if ($gap > 0 && $rest && (float) $line->amount > 0 && ! $account->glAccount->currency) {
                $expense = $this->expense($account, $line, ['gl_account_id' => GlAccount::where('account_code', Books::BANK_CHARGES)->value('id'), 'total' => $gap, 'note' => 'Kept by the bank or the card machine'], $by);
                $ids[] = $this->lineOf($expense->journal, $account);
                $gap = 0.0;
            }
            if ($gap != 0.0) {
                throw new BankFileException('These are '.$this->currency->say(abs($gap)).($gap > 0 ? ' more' : ' less').' than the bank says. The amounts must be the same.', 'match');
            }
            $this->join($line, $ids, 'hand', $by->id);
        });
    }

    public function unmatch(BankStatementLine $line): void
    {
        DB::transaction(function () use ($line) {
            $line = BankStatementLine::lockForUpdate()->findOrFail($line->id);
            $this->assertNotFinished($line);
            $line->journalLines()->detach();
            $line->update(['reconciled' => false, 'done_how' => null, 'done_by' => null]);
        });
    }

    /** It is not in the books: write it down now, with the date of the bank. */
    public function writeDown(BankStatementLine $line, string $what, array $data, User $by, int $branch, $slip = null): void
    {
        DB::transaction(function () use ($line, $what, $data, $by, $branch, $slip) {
            $line = $this->open($line);
            $account = $line->bankAccount;
            if ($account->glAccount->currency) {
                throw new BankFileException('This account is in another currency. Write it down on its own page first, then find it here.', 'what');
            }
            $in = (float) $line->amount > 0;
            $amount = abs((float) $line->amount);
            $on = $line->txn_date->toDateString();
            $words = mb_substr($line->description, 0, 100);
            $into = ['into' => $account->gl_account_id];
            $moves = app(CashMovementService::class);
            $journal = match ("{$what}|".($in ? 'in' : 'out')) {
                'customer|in' => app(ArReceiptService::class)->postReceipt($c = Customer::findOrFail($data['customer_id'] ?? 0), $branch, 'eft', $amount, $this->oldest(app(ArReceiptService::class)->openInvoices($c), $amount, 'document_id'), $words, $on, $by->id, $into)->gl_journal_id,
                'supplier|out' => app(ApPaymentService::class)->postPayment($s = Supplier::findOrFail($data['supplier_id'] ?? 0), $branch, 'eft', $amount, $this->oldestBills($s, $amount), $words, $on, $by->id, null, $into)->gl_journal_id,
                'expense|out' => $this->expense($account, $line, $data + ['total' => $amount], $by, $branch, $slip)->gl_journal_id,
                'takings|in' => $moves->bankTakings($branch, $amount, $account->gl_account_id, $by, $words, $on)->gl_journal_id,
                'owner|in' => $moves->owner('owner_in', $branch, $amount, $account->gl_account_id, $by, $words, $on)->gl_journal_id,
                'owner|out' => $moves->owner('owner_out', $branch, $amount, $account->gl_account_id, $by, $words, $on)->gl_journal_id,
                'own|in' => $moves->between($branch, (int) ($data['place_id'] ?? 0), $account->gl_account_id, $amount, $by, $words, $on)->gl_journal_id,
                'own|out' => $moves->between($branch, $account->gl_account_id, (int) ($data['place_id'] ?? 0), $amount, $by, $words, $on)->gl_journal_id,
                'other|in' => $this->gl->post('bank', $on, 'Other money in: '.$words, [['account' => $account->gl_account_id, 'debit' => $amount], ['account' => Books::OTHER_INCOME, 'credit' => $amount]], null, BankStatementLine::class, $line->id, $branch, $by->id)->id,
                default => throw new BankFileException('Say what it was.', 'what'),
            };
            $this->join($line, [$this->lineOf(GlJournal::findOrFail($journal), $account)], 'written', $by->id);
        });
    }

    private function expense(BankAccount $account, BankStatementLine $line, array $data, User $by, ?int $branch = null, $slip = null): Expense
    {
        return app(ExpenseService::class)->record(['branch_id' => $branch ?? app(BranchContext::class)->current()->id, 'expense_date' => $line->txn_date->toDateString(), 'paid_from' => 'bank', 'paid_account_id' => $account->gl_account_id,
            'reference' => mb_substr($line->description, 0, 100)] + $data, $by, $slip)->load('journal');
    }

    private function lineOf(GlJournal $journal, BankAccount $account): int
    {
        return $journal->lines()->where('account_id', $account->gl_account_id)->value('id') ?? throw new BankFileException('This did not go to '.$account->name.'.', 'what');
    }

    /** @return list<array> the oldest first, until the money is used */
    private function oldest(array $open, float $amount, string $key): array
    {
        $out = [];
        foreach ($open as $doc) {
            if ($amount <= 0.004) {
                break;
            }
            $take = round(min($amount, $doc['outstanding']), 2);
            $out[] = [$key => $doc['id'], 'amount' => $take];
            $amount = round($amount - $take, 2);
        }

        return $out;
    }

    private function oldestBills(Supplier $supplier, float $amount): array
    {
        $bills = app(ApPaymentService::class)->openInvoices($supplier);

        return array_map(fn ($a) => [($bills[$a['at']]['kind'] ?? 'invoice') === 'bill' ? 'expense_id' : 'supplier_invoice_id' => $bills[$a['at']]['id'], 'amount' => $a['amount']],
            $this->oldest(array_map(fn ($b, $i) => ['id' => $i, 'outstanding' => $b['outstanding']], $bills, array_keys($bills)), $amount, 'at'));
    }

    private function open(BankStatementLine $line): BankStatementLine
    {
        $line = BankStatementLine::lockForUpdate()->with('bankAccount.glAccount')->findOrFail($line->id);
        if ($line->reconciled) {
            throw new BankFileException('This line is done already.', 'match');
        }
        if (! $line->bankAccount->glAccount) {
            throw new BankFileException('Say first which account in the books this bank account is.', 'match');
        }

        return $line;
    }

    private function join(BankStatementLine $line, array $ids, string $how, ?int $by): void
    {
        $line->journalLines()->attach($ids);
        $line->update(['reconciled' => true, 'done_how' => $how, 'done_by' => $by]);
    }

    private function assertNotFinished(BankStatementLine $line): void
    {
        $to = $line->bankAccount->reconciled_to;
        if ($to && $line->txn_date->lte($to)) {
            throw new BankFileException('Everything up to '.$to->format('j M Y').' is finished and cannot be changed.', 'match');
        }
    }

    // ── Does it agree? ───────────────────────────────────────────────────

    /** @return array{on:?string,bank:?float,books:float,open:float,open_count:int,waiting:float,waiting_count:int,start:float,later:float,missing:float,can_finish:bool} */
    public function agreement(BankAccount $account): array
    {
        $on = ($account->statement_on ?? today())->toDateString();
        $from = $account->starts_on?->toDateString();
        $foreign = (bool) $account->glAccount?->currency;
        $sum = $foreign ? 'COALESCE(SUM(gl_journal_lines.amount_fc),0)' : 'COALESCE(SUM(gl_journal_lines.debit - gl_journal_lines.credit),0)';
        $books = fn () => GlJournalLine::query()->join('gl_journals as j', 'j.id', '=', 'gl_journal_lines.journal_id')->where('account_id', $account->gl_account_id)->where('j.status', '!=', 'void');
        $total = round((float) $books()->untilDay('j.journal_date', $on)->selectRaw("{$sum} AS n")->value('n'), 2);
        $open = $account->statementLines()->where('reconciled', false)->untilDay('txn_date', $on);
        $openSum = round((float) (clone $open)->sum('amount'), 2);
        $openCount = (clone $open)->count();
        if ($account->statement_balance === null || ! $from) {
            return ['on' => $account->statement_on?->toDateString(), 'bank' => null, 'books' => $total, 'open' => $openSum, 'open_count' => $openCount, 'waiting' => 0.0, 'waiting_count' => 0, 'start' => 0.0, 'later' => 0.0, 'missing' => 0.0, 'can_finish' => false];
        }
        $matched = fn () => $books()->join('bank_matches as m', 'm.gl_journal_line_id', '=', 'gl_journal_lines.id')->join('bank_statement_lines as s', 's.id', '=', 'm.bank_statement_line_id')->untilDay('s.txn_date', $on);
        $n = fn ($q) => round((float) $q->selectRaw("{$sum} AS n")->value('n'), 2);
        $since = $n($books()->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $on));
        $waiting = round($since - $n($matched()->fromDay('j.journal_date', $from)->untilDay('j.journal_date', $on)), 2);
        $later = $n($matched()->afterDay('j.journal_date', $on)); // written in our books after the last day of the statement
        $start = round((float) $account->opening_balance - ($total - $since) + $n($matched()->beforeDay('j.journal_date', $from)), 2);
        $lines = round((float) $account->statementLines()->untilDay('txn_date', $on)->sum('amount'), 2);
        $missing = round((float) $account->statement_balance - (float) $account->opening_balance - $lines, 2);

        return ['on' => $on, 'bank' => (float) $account->statement_balance, 'books' => $total, 'open' => $openSum, 'open_count' => $openCount, 'waiting' => $waiting,
            'waiting_count' => $this->waiting($account)->count(), 'start' => $start, 'later' => $later, 'missing' => $missing,
            'can_finish' => $openCount === 0 && $missing == 0.0 && (! $account->reconciled_to || $account->reconciled_to->toDateString() < $on)];
    }

    /** In our books, but the bank does not have it yet. */
    public function waiting(BankAccount $account): Builder
    {
        return $this->inBooks($account)->whereHas('journal', fn ($q) => $q->when($account->starts_on, fn ($j) => $j->fromDay('journal_date', $account->starts_on))->when($account->statement_on, fn ($j) => $j->untilDay('journal_date', $account->statement_on)));
    }

    public function finish(BankAccount $account, User $by): void
    {
        DB::transaction(function () use ($account, $by) {
            $account = BankAccount::lockForUpdate()->findOrFail($account->id);
            $now = $this->agreement($account);
            if (! $now['can_finish']) {
                throw new BankFileException($now['open_count'] > 0 ? "There are still {$now['open_count']} lines to do." : 'The lines do not add up to the balance of the bank yet.', 'finish');
            }
            $before = $account->reconciled_to?->toDateString();
            $account->update(['reconciled_to' => $now['on']]);
            app(AuditLogService::class)->record('money.bank_finished', $account, ['reconciled_to' => $before], ['reconciled_to' => $now['on'], 'bank' => $now['bank'], 'books' => $now['books'], 'waiting' => $now['waiting'], 'start' => $now['start']], userId: $by->id);
        });
    }

    /** What was it the last time the bank used these words? @return ?array{gl_account_id:int,payee:?string,supplier_id:?int,vat:bool} */
    public function lastTime(BankStatementLine $line): ?array
    {
        $plain = fn (string $s) => trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]/', ' ', strtolower($s))));
        $words = $plain($line->description);
        $begin = substr(trim(preg_replace('/[^A-Za-z ].*$/', '', $line->description)), 0, 12);
        $before = strlen($words) < 3 ? collect() : BankStatementLine::where('bank_account_id', $line->bank_account_id)->where('done_how', 'written')->where('amount', '<', 0)
            ->when($begin !== '', fn ($q) => $q->where('description', 'like', addcslashes($begin, '%_').'%'))->latest('id')->limit(200)->with('journalLines.journal')->get();
        foreach ($before as $old) {
            $journal = $old->journalLines->first()?->journal;
            if ($journal?->source_type === Expense::class && $plain($old->description) === $words && ($e = Expense::find($journal->source_id))) {
                return ['gl_account_id' => $e->gl_account_id, 'payee' => $e->payee, 'supplier_id' => $e->supplier_id, 'vat' => (float) $e->vat_amount > 0];
            }
        }
        if (preg_match('/\b(fees?|charges?|service fee|admin|commission)\b/', $words)) {
            return ['gl_account_id' => (int) GlAccount::where('account_code', Books::BANK_CHARGES)->value('id'), 'payee' => null, 'supplier_id' => null, 'vat' => (bool) GlAccount::where('account_code', Books::BANK_CHARGES)->value('default_vat')];
        }

        return null;
    }
}
