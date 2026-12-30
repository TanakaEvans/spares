<?php

namespace App\Fiscal;

use App\Fiscal\Jobs\SendFiscalReceipts;
use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Fiscal\Zimbabwe\FdmsException;
use App\Fiscal\Zimbabwe\ZimraPlug;
use App\Services\SettingsService;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Fiscal receipts (docs/product/15-fiscalisation.md). seal() signs inside the
 * posting of a sale and never waits for the tax office. work() sends what is
 * waiting, strictly in order: day opened, its receipts, day closed, next day.
 */
class FiscalService
{
    /** Longest that one run may take; the lock outlives it. */
    private const RUN = 240;

    public function __construct(private readonly SettingsService $settings) {}

    public function plug(FiscalDevice $device): Plug
    {
        return match ($device->country) {
            'ZW' => app(ZimraPlug::class),
            default => throw new LogicException("No fiscal receipts for {$device->country}."),
        };
    }

    /**
     * Call inside the transaction that posts the sale: both exist, or neither.
     * Null: this branch does not make fiscal receipts. A return of a sale that
     * was not fiscal is not fiscal either: do not call this for it.
     */
    public function seal(int $branchId, FiscalSale $sale): ?FiscalReceipt
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('seal() belongs inside the transaction of the sale.');
        }
        $device = FiscalDevice::where('branch_id', $branchId)->lockForUpdate()->first();
        if (! $device?->counts() || $this->isPractice()) {
            return null;
        }
        if ($device->stopped_because) {
            throw new FiscalException($device->stopped_because, ['device' => $device->device_no]);
        }

        $day = $this->today($device);
        $last = $day->receipts()->latest('counter')->first();
        $at = now()->startOfSecond();
        $before = $last ?? $device->receipts()->latest('global_no')->first(); // also over the end of a day
        $earliest = max($before?->sealed_at, $day->opened_at)->copy()->addSecond();
        $at = $at->lt($earliest) ? $earliest : $at; // two receipts never share a second
        [$globalNo, $counter] = [$device->last_global_no + 1, ($last?->counter ?? 0) + 1];
        $sealed = $this->plug($device)->seal($device, $sale, $globalNo, $counter, $at, $last?->hash);

        $receipt = FiscalReceipt::create($sealed + [
            'fiscal_device_id' => $device->id, 'fiscal_day_id' => $day->id, 'original_id' => $sale->original?->id,
            'document_type' => $sale->document?->getMorphClass(), 'document_id' => $sale->document?->getKey(),
            'counter' => $counter, 'global_no' => $globalNo, 'invoice_no' => $sale->invoiceNo, 'sealed_at' => $at,
        ]);
        $device->update(['last_global_no' => $globalNo]);
        SendFiscalReceipts::dispatch($device->id);

        return $receipt;
    }

    /** Close the day of a branch, for example at cash-up. The next sale opens a new one. */
    public function closeDay(FiscalDevice $device): ?FiscalDay
    {
        $day = DB::transaction(function () use ($device) {
            $device = FiscalDevice::lockForUpdate()->findOrFail($device->id);
            $day = $device->days()->whereNull('closed_at')->first();

            return $day ? $this->close($device, $day) : null;
        });
        if ($day) {
            SendFiscalReceipts::dispatch($device->id);
        }

        return $day;
    }

    /** Close a day whose hour has come (rule of the shop), or that is about to be too long. */
    public function closeIfDue(FiscalDevice $device): void
    {
        $day = $device->days()->whereNull('closed_at')->first();
        if ($day && $this->closesAt($device, $day)->lte(now())) {
            $this->closeDay($device);
        }
    }

    private function closesAt(FiscalDevice $device, FiscalDay $day): Carbon
    {
        $longest = $day->opened_at->copy()->addHours($this->plug($device)->longestDay($device))->subMinutes(30);
        $hour = $this->settings->get('tax.fiscal_day_closes', $device->branch_id);
        if (! $hour) {
            return $longest;
        }
        $wanted = $day->opened_at->copy()->setTimeFromTimeString($hour);

        return min($wanted->lte($day->opened_at) ? $wanted->addDay() : $wanted, $longest);
    }

    /** Send what is waiting. Safe to call at any time and by two at once: the second goes home. */
    public function work(FiscalDevice $device, bool $now = false): void
    {
        if (! $device->certificate || $this->isPractice() || (! $now && $device->next_try_at?->isFuture())) {
            return;
        }
        $lock = Cache::lock("fiscal.{$device->device_no}.".($device->live ? 'live' : 'test'), self::RUN + 90);
        if (! $lock->get()) {
            return;
        }
        try {
            $problem = $this->sendAll($device->refresh(), now()->addSeconds(self::RUN));
            $device->update(['problem' => $problem, 'tries' => 0, 'next_try_at' => $problem ? now()->addMinutes(30) : null]);
        } catch (FdmsException $e) {
            $tries = min($device->tries + 1, 10);
            $device->update(['problem' => $e->canRetry ? null : $e->userMessage(), 'tries' => $tries, 'next_try_at' => now()->addMinutes(min(2 ** ($tries - 1), 30))]);
        } finally {
            $lock->release();
        }
    }

    /** @return string|null what a person must look at */
    private function sendAll(FiscalDevice $device, \DateTimeInterface $until): ?string
    {
        $plug = $this->plug($device);
        if (! $device->config_at || $device->config_at->lt(now()->subHours(6))) {
            $this->refresh($device, $plug);
            if ($device->stopped_because) {
                return $device->stopped_because;
            }
        }
        $this->closeIfLong($device, $plug);

        foreach ($device->days()->whereNull('accepted_at')->orderBy('day_no')->get() as $day) {
            if (! $day->open_sent_at) {
                $this->ask($device, 'open', fn () => $plug->sendOpening($device, $day));
                $day->update(['open_sent_at' => now()]);
            }
            while ($receipt = $day->receipts()->whereNull('sent_at')->orderBy('global_no')->first()) {
                $answer = $this->ask($device, 'receipt', fn () => $plug->sendReceipt($device, $receipt), $receipt->id);
                $receipt->update(['sent_at' => now(), 'answer_no' => $answer['answer_no'], 'answer' => $answer['answer']]);
                if ($answer['problem']) {
                    $this->write($device, 'receipt', false, $answer['problem'], $receipt->id);
                }
                if (now()->gte($until)) {
                    return null;
                }
            }
            if (! $day->refresh()->closed_at) {
                return $this->refused($day);
            }
            if (! $this->finish($device, $plug, $day)) {
                return $this->refused($day) ?? ($day->answer['problem'] ?? null);
            }
        }

        return null;
    }

    /** @return bool the tax office has closed this day, so the next one may be opened there */
    private function finish(FiscalDevice $device, Plug $plug, FiscalDay $day): bool
    {
        if (! $day->close_sent_at || isset($day->answer['problem'])) {
            $this->ask($device, 'close', fn () => $plug->sendClosing($device, $day));
            $day->update(['close_sent_at' => now(), 'answer' => null]);
        }
        $status = $this->ask($device, 'status', fn () => $plug->dayStatus($device, $day));
        if ($status['problem']) {
            $this->write($device, 'close', false, $status['problem']);
        }
        if ($status['done'] || $status['problem']) {
            $day->update(['accepted_at' => $status['done'] ? now() : null, 'answer' => array_filter(['problem' => $status['problem']]) + $status['answer']]);
        }

        return $status['done'];
    }

    /** Settings of the tax office. A day is closed first when the VAT number changed (specification, chapter 9). */
    private function refresh(FiscalDevice $device, Plug $plug): void
    {
        $theirs = $this->ask($device, 'status', fn () => $plug->lastNumber($device));
        if ($theirs > $device->last_global_no) {
            $device->update(['stopped_because' => "The tax office has receipt {$theirs} of this branch, but these books end at {$device->last_global_no}. They were probably put back from a backup. Ask for help before you sell."]);
            Log::critical('fiscal.behind', ['device' => $device->device_no, 'theirs' => $theirs, 'ours' => $device->last_global_no]);

            return;
        }
        $new = $this->ask($device, 'config', fn () => $plug->refresh($device));
        DB::transaction(function () use ($device, $new) {
            $locked = FiscalDevice::lockForUpdate()->findOrFail($device->id);
            $day = $locked->days()->whereNull('closed_at')->first();
            if ($day && ($locked->config['vatNumber'] ?? null) !== ($new['config']['vatNumber'] ?? null)) {
                $this->close($locked, $day);
            }
            $locked->update($new);
        });
        $device->refresh();
    }

    /** The open day, or a new one. A day that is too old is closed first. */
    private function today(FiscalDevice $device): FiscalDay
    {
        $day = $device->days()->whereNull('closed_at')->first();
        if ($day && $day->opened_at->copy()->addHours($this->plug($device)->longestDay($device))->lte(now()->addMinute())) {
            $this->close($device, $day);
            $day = null;
        }

        return $day ?? $device->days()->create(['day_no' => (int) $device->days()->max('day_no') + 1, 'opened_at' => now()->startOfSecond()->subSecond()]);
    }

    private function closeIfLong(FiscalDevice $device, Plug $plug): void
    {
        $day = $device->days()->whereNull('closed_at')->first();
        if ($day && $day->opened_at->copy()->addHours($plug->longestDay($device))->lte(now()->addMinutes(30))) {
            DB::transaction(fn () => $this->close($device->newQuery()->lockForUpdate()->findOrFail($device->id), $day->refresh()));
        }
    }

    private function close(FiscalDevice $device, FiscalDay $day): FiscalDay
    {
        if (! $day->closed_at) {
            $day->update(['closing' => $this->plug($device)->close($device, $day), 'closed_at' => now()]);
        }

        return $day;
    }

    private function refused(FiscalDay $day): ?string
    {
        $receipt = $day->receipts()->whereNotNull('sent_at')->get()->first(fn ($r) => ! empty($r->answer['problem']));

        return $receipt ? "Receipt {$receipt->invoice_no}: {$receipt->answer['problem']}" : null;
    }

    private function ask(FiscalDevice $device, string $step, Closure $question, ?int $receiptId = null): mixed
    {
        try {
            $answer = $question();
        } catch (FdmsException $e) {
            $this->write($device, $step, false, $e->getMessage(), $receiptId);
            throw $e;
        }
        if (in_array($step, ['open', 'close'], true)) {
            $this->write($device, $step, true);
        }

        return $answer;
    }

    private function write(FiscalDevice $device, string $step, bool $ok, ?string $said = null, ?int $receiptId = null): void
    {
        DB::table('fiscal_messages')->insert(['fiscal_device_id' => $device->id, 'fiscal_receipt_id' => $receiptId, 'step' => $step, 'ok' => $ok,
            'said' => $said === null ? null : mb_substr($said, 0, 500), 'created_at' => now()]);
    }

    /** Made-up sales never go to a tax office. */
    private function isPractice(): bool
    {
        return config('tenancy.enabled') && (bool) tenant()?->practice_of;
    }
}
