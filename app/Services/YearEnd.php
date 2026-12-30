<?php

namespace App\Services;

use App\Exceptions\BooksRefusedException;
use App\Models\BankStatementLine;
use App\Models\GlPeriod;
use App\Models\GlYear;
use App\Models\GoodsReceivedNote;
use App\Models\SupplierInvoice;
use App\Models\TillShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What is still open at the end of a month, and closing a year for good (7.14, 7.8). */
class YearEnd
{
    public function __construct(private readonly LedgerReportService $ledger, private readonly Companies $companies, private readonly FeatureService $features, private readonly AuditLogService $audit) {}

    /** No more changes in this year. Income and costs start at nothing in the next one by themselves. */
    public function close(GlYear $year, User $by): GlYear
    {
        return DB::transaction(function () use ($year, $by) {
            $year = GlYear::lockForUpdate()->with('periods')->findOrFail($year->id);
            if ($year->status !== 'open') {
                throw new BooksRefusedException("{$year->name} is closed already.");
            }
            if ($open = $year->periods->where('status', 'open')->sortBy('period_number')->first()) {
                throw new BooksRefusedException("Close {$open->name} first. Every month of the year must be closed.");
            }
            if ($before = GlYear::ofCompany($year->company_id)->beforeDay('end_date', $year->start_date)->where('status', 'open')->orderBy('start_date')->first()) {
                throw new BooksRefusedException("Close {$before->name} first.");
            }
            [$from, $to] = [$year->start_date->toDateString(), $year->end_date->toDateString()];
            $scope = $this->scope($year);
            $trial = $this->ledger->trialBalance($to, $scope);
            if (! $trial['balanced']) {
                throw new BooksRefusedException('Debit and credit are not the same. Look at the System check first.');
            }
            $result = $this->ledger->incomeStatement($from, $to, $scope)['net_profit'];
            $year->periods()->update(['status' => 'locked']);
            $year->update(['status' => 'closed', 'result' => $result, 'figures' => $trial, 'closed_by' => $by->id, 'closed_at' => now()]);
            $this->audit->record('money.year_closed', $year, null, ['year' => $year->name, 'result' => $result], null, $by->id);

            return $year;
        });
    }

    /** @return list<array{text:string,count:int,route:string,params:array}> only what is still open */
    public function stillOpen(GlPeriod $period): array
    {
        $scope = $this->scope($period->year);
        $in = fn ($q) => $scope === null ? $q : $q->whereIn('branch_id', $scope);
        $end = $period->end_date;
        $list = [
            ['deliveries without the invoice of the supplier', 'purchasing.invoices.index', [], fn () => $in(GoodsReceivedNote::where('status', 'posted'))->untilDay('received_date', $end)->whereNotIn('id', SupplierInvoice::whereIn('status', ['matched', 'posted'])->select('grn_id'))->count()],
            ['bank lines without an entry in the books', 'finance.bank.index', [], fn () => $this->features->enabled('money.bank_import') ? BankStatementLine::where('reconciled', false)->fromDay('txn_date', $period->start_date)->untilDay('txn_date', $end)->count() : 0],
            ['shifts that are not ended', 'finance.shifts.index', [], fn () => $in(TillShift::whereNull('closed_at'))->untilDay('opened_at', $end)->count()],
        ];

        return collect($list)->map(fn ($l) => ['text' => $l[0], 'route' => $l[1], 'params' => $l[2], 'count' => $l[3]()])->where('count', '>', 0)->values()->all();
    }

    /** @return list<int>|null */
    private function scope(GlYear $year): ?array
    {
        return $this->companies->many() ? $this->companies->branches($year->company_id ?? $this->companies->first()->id) : null;
    }
}
