<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CustomerReceipt;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\GlJournal;
use App\Models\GlPeriod;
use App\Models\SalesDocument;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Health\HealthCheckRunner;
use Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** Everything an auditor asks for, in one file they can check for themselves (7.14). */
class AuditPack
{
    public function __construct(private readonly MonthPack $month, private readonly AccountantFiles $files, private readonly JournalSourceResolver $sources, private readonly HealthCheckRunner $checks) {}

    /** @return string the path of the ZIP; the caller deletes it */
    public function build(string $from, string $to, bool $slips = false): string
    {
        $dir = storage_path('app/private/audit-pack-'.uniqid());
        File::ensureDirectoryExists($dir);
        try {
            $this->month->write($dir, $from, $to);
            $sheet = fn (string $name, array $heading, iterable $rows) => $this->files->write("{$dir}/{$name}.csv", $heading, $rows);
            $sheet('10 Every line with its document', ['Entry', 'Date', 'Kind', 'Account', 'Name', 'Debit', 'Credit', 'Words', 'Document', 'Department', 'Branch', 'Written by', 'Written at', 'Taken back'], $this->lines($from, $to));
            $sheet('11 Documents', ['Kind', 'Number', 'Date', 'Who', 'Before VAT', 'VAT', 'Total', 'Status', 'Entry'], $this->documents($from, $to));
            $sheet('12 What was changed', ['When', 'Who', 'What', 'Which', 'Before', 'After', 'Note'], AuditLog::with('user:id,name')->fromDay('created_at', $from)->untilDay('created_at', $to)->orderBy('id')->lazy(500)
                ->map(fn (AuditLog $a) => [$a->created_at->toDateTimeString(), $a->user?->name ?? 'The system', $a->action, $a->label, $a->before ? json_encode($a->before, JSON_UNESCAPED_UNICODE) : '', $a->after ? json_encode($a->after, JSON_UNESCAPED_UNICODE) : '', $a->note]));
            $sheet('13 Months', ['Year', 'Month', 'Status', 'Closed by', 'Closed at'], GlPeriod::with('year.company:id,name')->fromDay('end_date', $from)->untilDay('start_date', $to)->orderBy('start_date')->get()
                ->map(fn (GlPeriod $p) => [trim($p->year->name.' '.$p->year->company?->name), $p->name, $p->status, User::whereKey($p->closed_by)->value('name') ?? '', $p->closed_at ? (string) $p->closed_at : '']));
            $sheet('14 Things we own', ['Number', 'Name', 'Bought', 'Price', 'Written off', 'Worth', 'Gone on', 'Gone for'], FixedAsset::with('writtenOffMonths')->orderBy('id')->lazy(200)
                ->map(fn (FixedAsset $a) => [$a->asset_number, $a->name, $a->bought_on->toDateString(), $a->cost, $a->writtenOff(), $a->worth(), $a->gone_on?->toDateString() ?? '', $a->gone_for ?? '']));
            $sheet('15 People', ['Name', 'Roles', 'Branches', 'May sign in'], User::with('roles:id,name', 'branches:id,name')->orderBy('name')->get()
                ->map(fn (User $u) => [$u->name, $u->roles->pluck('name')->join(', '), $u->branches->pluck('name')->join(', '), $u->is_active ? 'yes' : 'no']));
            $sheet('16 System check', ['Part', 'What', 'Result', 'Words'], collect($this->checks->run()['groups'])->flatten(1)->map(fn ($r) => [$r['group'], $r['label'], $r['status'], $r['message']]));
            if ($slips) {
                $this->slips($dir, $from, $to);
            }
            $this->sums($dir);

            $zip = new ZipArchive;
            $zip->open($path = "{$dir}.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach (File::allFiles($dir) as $file) {
                $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
            }
            $zip->close();

            return $path;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    private function lines(string $from, string $to): Generator
    {
        foreach (GlJournal::with('lines.account:id,account_code,name', 'lines.department:id,name', 'branch:id,name', 'postedBy:id,name', 'reversingJournal:id,journal_number')->fromDay('journal_date', $from)->untilDay('journal_date', $to)->orderBy('id')->lazy(500)->chunk(500) as $some) {
            $links = $this->sources->resolveMany($some->collect());
            foreach ($some as $j) {
                foreach ($j->lines as $l) {
                    yield [$j->journal_number, $j->journal_date->toDateString(), $j->journal_type, $l->account->account_code, $l->account->name, $l->debit, $l->credit, $l->description ?: $j->description,
                        $links["{$j->source_type}:{$j->source_id}"]['label'] ?? $j->reference ?? '', $l->department?->name ?? '', $j->branch?->name ?? '', $j->postedBy?->name ?? 'The system', (string) $j->posted_at, $j->reversingJournal?->journal_number ?? ''];
                }
            }
        }
    }

    private function documents(string $from, string $to): Generator
    {
        $entry = GlJournal::query()->select('journal_number')->whereColumn('gl_journals.id', 'gl_journal_id');
        $in = fn ($query, string $day) => $query->fromDay($day, $from)->untilDay($day, $to)->addSelect(['entry' => $entry])->orderBy('id')->lazy(500);
        foreach ($in(SalesDocument::query()->select('*')->with('customer:id,name')->whereIn('document_type', ['invoice', 'credit_note'])->whereNotNull('gl_journal_id'), 'document_date') as $d) {
            yield [$d->document_type === 'invoice' ? 'Invoice' : 'Credit note', $d->document_number, $d->document_date->toDateString(), $d->customer?->name, $d->subtotal_excl, $d->vat_amount, $d->total_incl, $d->status, $d->entry];
        }
        foreach ($in(CustomerReceipt::query()->select('*')->with('customer:id,name'), 'receipt_date') as $d) {
            yield ['Payment from a customer', $d->receipt_number, $d->receipt_date->toDateString(), $d->customer?->name, '', '', $d->amount, '', $d->entry];
        }
        foreach ($in(SupplierInvoice::query()->select('*')->with('supplier:id,name'), 'invoice_date') as $d) {
            yield ['Invoice of a supplier', "{$d->invoice_number} ({$d->supplier_ref})", $d->invoice_date->toDateString(), $d->supplier?->name, $d->subtotal, $d->vat_amount, $d->total, $d->status, $d->entry];
        }
        foreach ($in(SupplierPayment::query()->select('*')->with('supplier:id,name'), 'payment_date') as $d) {
            yield ['Payment to a supplier', $d->payment_number, $d->payment_date->toDateString(), $d->supplier?->name, '', '', $d->amount, '', $d->entry];
        }
        foreach ($in(Expense::query()->select('*')->with('supplier:id,name'), 'expense_date') as $d) {
            yield ['Expense', $d->expense_number, $d->expense_date->toDateString(), $d->paidTo(), $d->amount_excl, $d->vat_amount, $d->total, $d->status, $d->entry];
        }
    }

    private function slips(string $dir, string $from, string $to): void
    {
        File::ensureDirectoryExists("{$dir}/17 Slips");
        foreach (Expense::whereNotNull('slip_path')->fromDay('expense_date', $from)->untilDay('expense_date', $to)->lazyById(200) as $e) {
            $disk = Storage::disk('local');
            if ($disk->exists($e->slip_path)) {
                File::copy($disk->path($e->slip_path), "{$dir}/17 Slips/{$e->expense_number}.".pathinfo($e->slip_path, PATHINFO_EXTENSION));
            }
        }
    }

    /** So that anybody can see that nothing was changed after this pack was made. */
    private function sums(string $dir): void
    {
        $lines = [];
        foreach (File::allFiles($dir) as $file) {
            $lines[] = hash_file('sha256', $file->getPathname()).'  '.str_replace('\\', '/', $file->getRelativePathname());
        }
        File::put("{$dir}/checksums.txt", implode("\n", $lines)."\n");
    }
}
