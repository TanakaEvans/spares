<?php

namespace App\Services;

use App\Exceptions\BooksRefusedException;
use App\Exceptions\ClosedPeriodException;
use App\Models\AssetMonth;
use App\Models\FixedAsset;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\User;
use App\Support\Books;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Things we own for years: bought, a part written off each month, and gone (7.14). */
class Assets
{
    public const KINDS = [Books::EQUIPMENT => 'Equipment', Books::VEHICLES => 'Vehicle'];

    public const ENTERED_AS = ['bank' => 'Paid from the bank', 'owner' => 'Paid by the owner', 'had' => 'We had it already', 'books' => 'It is in the books already'];

    public function __construct(private readonly GlPostingService $gl, private readonly NumberSequenceService $sequences, private readonly CashPlaces $cash, private readonly AuditLogService $audit) {}

    /** @param array{name:string,serial?:?string,branch_id:int,department_id?:?int,kind:string,bought_on:string,cost:float,vat?:?float,worth_at_end?:?float,written_off_before?:?float,months:int,entered_as:string,bank_id?:?int} $data */
    public function add(array $data, User $by): FixedAsset
    {
        $cost = round((float) $data['cost'], 2);
        $before = round((float) ($data['written_off_before'] ?? 0), 2);
        $end = round((float) ($data['worth_at_end'] ?? 0), 2);
        $how = $data['entered_as'];
        $vat = in_array($how, ['bank', 'owner'], true) ? round((float) ($data['vat'] ?? 0), 2) : 0.0;
        if ($before > 0 && ! in_array($how, ['had', 'books'], true)) {
            throw new BooksRefusedException('Something new has nothing written off yet.', 'written_off_before');
        }
        if ($end + $before > $cost + 0.004) {
            throw new BooksRefusedException('What it is worth at the end and what is already written off are together more than the price.', 'worth_at_end');
        }

        return DB::transaction(function () use ($data, $by, $cost, $before, $end, $how, $vat) {
            $branch = (int) $data['branch_id'];
            $account = GlAccount::where('account_code', $data['kind'])->firstOrFail();
            $asset = FixedAsset::create([
                'asset_number' => $this->sequences->next('asset', $branch), 'name' => $data['name'], 'serial' => $data['serial'] ?? null, 'branch_id' => $branch, 'department_id' => $data['department_id'] ?? null,
                'account_id' => $account->id, 'bought_on' => $data['bought_on'], 'cost' => $cost, 'worth_at_end' => $end, 'written_off_before' => $before, 'months' => (int) $data['months'], 'entered_as' => $how, 'created_by' => $by->id,
                // What we had already is written off by us from this month; before that is `written_off_before`.
                'first_month' => ($how === 'had' || $before > 0 ? today() : Carbon::parse($data['bought_on']))->startOfMonth()->toDateString(),
            ]);
            $words = "{$asset->asset_number} {$asset->name}";
            $lines = match ($how) {
                'books' => [],
                'had' => [['account' => $account, 'debit' => $cost], $before > 0 ? ['account' => Books::WRITTEN_OFF, 'credit' => $before] : null, $cost - $before > 0.004 ? ['account' => Books::OPENING, 'credit' => round($cost - $before, 2)] : null],
                default => [['account' => $account, 'debit' => $cost], $vat > 0 ? ['account' => Books::VAT_INPUT, 'debit' => $vat] : null,
                    ['account' => $how === 'owner' ? Books::OWNER_LOAN : $this->bank($data['bank_id'] ?? null), 'credit' => round($cost + $vat, 2)]],
            };
            if ($lines !== []) {
                $journal = $this->gl->post('asset', $how === 'had' ? today() : $asset->bought_on, $words, array_values(array_filter($lines)), $asset->asset_number, FixedAsset::class, $asset->id, $branch, $by->id, fromSubLedger: true, shift: false);
                $asset->update(['journal_id' => $journal->id]);
            }

            return $asset;
        });
    }

    /** The part of each finished month that is not in the books yet. @return int how many */
    public function writeOff(?CarbonInterface $until = null, ?FixedAsset $only = null): int
    {
        $last = Carbon::parse($until ?? today())->startOfMonth()->subMonthNoOverflow(); // the last month that is over
        $n = 0;
        foreach (FixedAsset::whereNull('gone_on')->when($only, fn ($q) => $q->whereKey($only->id))->with('writtenOffMonths')->orderBy('id')->lazy(200) as $asset) {
            for ($month = $asset->first_month->copy(), $i = 1; $month->lte($last) && $i <= $asset->months; $month->addMonthNoOverflow(), $i++) {
                if (! $asset->writtenOffMonths->contains(fn (AssetMonth $m) => $m->month->isSameDay($month))) {
                    $n += $this->oneMonth($asset, $month->copy(), $this->part($asset, $i)) ? 1 : 0;
                }
            }
        }

        return $n;
    }

    /** What month number `$i` takes: the cents are spread, and the last month ends exactly right. */
    public function part(FixedAsset $asset, int $i): float
    {
        $all = (float) $asset->cost - (float) $asset->worth_at_end - (float) $asset->written_off_before;
        $upTo = fn (int $n) => round($all * min($n, $asset->months) / $asset->months, 2);

        return round($upTo($i) - $upTo($i - 1), 2);
    }

    /** Sold, stolen or thrown away. `$for`: before VAT. */
    public function gone(FixedAsset $asset, string $on, float $for, float $vat, ?int $bank, ?string $note, User $by): FixedAsset
    {
        return DB::transaction(function () use ($asset, $on, $for, $vat, $bank, $note, $by) {
            $asset = FixedAsset::lockForUpdate()->findOrFail($asset->id);
            $day = Carbon::parse($on);
            if ($asset->gone_on) {
                throw new BooksRefusedException('This is gone already.');
            }
            if ($day->lt($asset->bought_on) || $day->isFuture()) {
                throw new BooksRefusedException('Choose a day between the day it was bought and today.', 'gone_on');
            }
            if ($asset->writtenOffMonths()->fromDay('month', $day)->exists()) {
                throw new BooksRefusedException('Later months are written off already. Choose a later day.', 'gone_on');
            }
            $this->writeOff($day, $asset);
            $asset->load('writtenOffMonths');
            $off = $asset->writtenOff();
            $difference = round($for - ((float) $asset->cost - $off), 2);
            $lines = array_values(array_filter([
                $for + $vat > 0 ? ['account' => $this->bank($bank), 'debit' => round($for + $vat, 2)] : null,
                $off > 0 ? ['account' => Books::WRITTEN_OFF, 'debit' => $off] : null,
                $difference < 0 ? ['account' => Books::SOLD_AT_LOSS, 'debit' => -$difference, 'department' => $asset->department_id] : null,
                ['account' => $asset->account_id, 'credit' => (float) $asset->cost],
                $vat > 0 ? ['account' => Books::VAT_OUTPUT, 'credit' => $vat] : null,
                $difference > 0 ? ['account' => Books::OTHER_INCOME, 'credit' => $difference, 'department' => $asset->department_id] : null,
            ]));
            $journal = $this->gl->post('asset', $day, "{$asset->asset_number} {$asset->name} is gone".($note ? ": {$note}" : ''), $lines, $asset->asset_number, FixedAsset::class, $asset->id, $asset->branch_id, $by->id, fromSubLedger: true, shift: false);
            $asset->update(['gone_on' => $day->toDateString(), 'gone_for' => $for, 'gone_note' => $note, 'gone_journal_id' => $journal->id]);
            $this->audit->record('money.asset_gone', $asset, null, ['for' => $for, 'result' => $difference], $note, $by->id, $asset->branch_id);

            return $asset;
        });
    }

    /** What the list says, beside the accounts. @return array{list:array{0:float,1:float},books:array{0:float,1:float}} price and written off */
    public function check(): array
    {
        $here = FixedAsset::whereNull('gone_on');

        return ['list' => [round((float) (clone $here)->sum('cost'), 2), round((float) (clone $here)->sum('written_off_before') + (float) AssetMonth::whereIn('fixed_asset_id', (clone $here)->select('id'))->sum('amount'), 2)],
            'books' => [round(array_sum(array_map(fn ($code) => $this->gl->accountBalance((string) $code), array_keys(self::KINDS))), 2), $this->gl->accountBalance(Books::WRITTEN_OFF)]];
    }

    private function oneMonth(FixedAsset $asset, Carbon $month, float $amount): bool
    {
        return DB::transaction(function () use ($asset, $month, $amount) {
            // The unique pair makes sure that two runs at the same time write it once.
            if (AssetMonth::insertOrIgnore(['fixed_asset_id' => $asset->id, 'month' => $month->toDateString(), 'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]) === 0) {
                return false;
            }
            if ($amount > 0) {
                $journal = $this->monthEnd($month, $asset->branch_id, fn ($on) => $this->gl->post('asset', $on, "{$asset->asset_number} {$asset->name}: ".$month->format('F Y'), [
                    ['account' => Books::DEPRECIATION, 'debit' => $amount, 'department' => $asset->department_id], ['account' => Books::WRITTEN_OFF, 'credit' => $amount],
                ], $asset->asset_number, FixedAsset::class, $asset->id, $asset->branch_id, fromSubLedger: true, shift: false));
                AssetMonth::where('fixed_asset_id', $asset->id)->onDay('month', $month)->update(['journal_id' => $journal->id]);
            }

            return true;
        });
    }

    /** On the last day of the month; when that month is closed, today. @param callable(CarbonInterface):GlJournal $post */
    public function monthEnd(CarbonInterface $month, int $branch, callable $post): GlJournal
    {
        $on = Carbon::parse($month)->endOfMonth()->startOfDay();
        try {
            $this->gl->openPeriodFor($on, $branch);
        } catch (ClosedPeriodException) {
            $on = today();
        }

        return $post($on);
    }

    private function bank(?int $id): GlAccount
    {
        return ($id ? $this->cash->banksHere()->firstWhere('id', $id) : $this->cash->banksHere()->first()) ?? throw new BooksRefusedException('Choose the bank account.', 'bank_id');
    }
}
