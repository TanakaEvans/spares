<?php

namespace App\Platform\Services;

use App\Platform\Exceptions\RefusedException;
use App\Platform\Billing\PaymentGateway;
use App\Platform\Models\Business;
use App\Platform\Models\PaymentMethod;
use App\Platform\Models\PlatformBankLine;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\PlatformPayment;
use App\Platform\Models\Subscription;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Our own invoices and the money for them. An invoice is never changed, only credited. */
class BillingService
{
    public function __construct(private readonly SubscriptionService $subscriptions, private readonly PlatformRules $rules) {}

    /** Once a day, and safe to run again: roll periods, invoice, remind, try cards, work out statuses. */
    public function daily(): array
    {
        $done = ['invoiced' => 0, 'reminded' => 0, 'charged' => 0, 'faults' => []];
        foreach (Subscription::with('planVersion.plan', 'business')->whereNull('closed_on')->get() as $sub) {
            try {
                $this->roll($sub);
                $done['invoiced'] += (int) $this->issueUpcoming($sub);
                $done['charged'] += $this->tryCard($sub);
                $done['reminded'] += $this->remind($sub);
                $this->subscriptions->refresh($sub);
            } catch (Throwable $e) {
                Log::error('platform.billing_failed', ['business' => $sub->business_id, 'error' => $e->getMessage()]);
                $done['faults'][] = "{$sub->business_id}: {$e->getMessage()}";
            }
        }

        return $done;
    }

    /** Move on to the new period on its first day, and take over a waiting change of plan. */
    private function roll(Subscription $sub): void
    {
        if ($sub->cancel_on?->lt(today())) {
            $sub->update(['closed_on' => $sub->cancel_on->addDay()]);

            return;
        }
        while ($sub->nextStart()->lte(today())) {
            $this->issueUpcoming($sub);
            $start = $sub->nextStart();
            $period = $sub->next_period ?? $sub->period;
            $anchor = $sub->anchor_day ?? $start->day;
            $sub->update([
                'anchor_day' => $anchor, 'period_starts_on' => $start, 'period_ends_on' => $this->endOf($start, $period, $anchor),
                'plan_version_id' => $sub->next_plan_version_id ?? $sub->plan_version_id, 'period' => $period,
                'next_plan_version_id' => null, 'next_period' => null,
            ]);
            $sub->load('planVersion.plan');
        }
    }

    /** Last day of a period. Someone who started on the 31st is charged on the last day of shorter months, then the 31st again. */
    private function endOf(CarbonImmutable $start, string $period, int $anchor): CarbonImmutable
    {
        $month = $start->startOfMonth()->addMonths($period === 'year' ? 12 : 1);

        return $month->day(min($anchor, $month->daysInMonth))->subDay();
    }

    /** The invoice for the next period, a few days before it starts. Never twice for the same period. */
    public function issueUpcoming(Subscription $sub): bool
    {
        $start = $sub->nextStart();
        if ($sub->cancel_on || $this->subscriptions->statusOn($sub) === 'paused' || today()->toImmutable()->lt($start->subDays($this->rules->int('invoice_days_before', $sub)))) {
            return false;
        }
        $key = "{$sub->business_id}:{$start->toDateString()}";
        if (PlatformInvoice::where('cycle_key', $key)->exists()) {
            return false;
        }
        $period = $sub->next_period ?? $sub->period;
        $version = $sub->nextPlanVersion ?? $sub->planVersion;
        $lines = $this->subscriptions->lines($sub, $version, $period, $start);
        if (array_sum(array_column($lines, 'amount')) <= 0) {
            return false;
        }
        $this->issue($sub, $lines, $start, [
            'cycle_key' => $key, 'period_from' => $start, 'period_to' => $this->endOf($start, $period, $sub->anchor_day ?? $start->day),
        ]);

        return true;
    }

    /** Something bought in the middle of a period. */
    public function extra(Subscription $sub, string $label, float $amount): PlatformInvoice
    {
        return $this->issue($sub, [['label' => $label, 'amount' => $amount]], today()->toImmutable()->addDays(7), [
            'period_from' => today(), 'period_to' => $sub->period_ends_on,
        ]);
    }

    /** After a change: an invoice for the next period that nobody paid yet is credited and made again. */
    public function redoUpcoming(Subscription $sub): void
    {
        $sub->refresh();
        $open = PlatformInvoice::where('business_id', $sub->business_id)->where('kind', 'invoice')->whereNotNull('cycle_key')
            ->afterDay('period_from', today())->first();
        if ($open && $open->paid == 0.0 && $open->status === 'open') {
            $this->credit($open, 'Replaced after a change of plan');
        }
        $this->issueUpcoming($sub);
    }

    /** @param list<array{label:string,amount:float}> $lines */
    private function issue(Subscription $sub, array $lines, CarbonImmutable $due, array $more = []): PlatformInvoice
    {
        $invoice = DB::connection('central')->transaction(function () use ($sub, $lines, $due, $more) {
            $gross = round(array_sum(array_column($lines, 'amount')), 2);
            $discount = $this->subscriptions->discount($sub, $gross, isset($more['cycle_key']) ? $due : null);
            if ($discount > 0) {
                $lines[] = ['label' => 'Discount '.rtrim(rtrim(number_format($sub->discount_pct, 2), '0'), '.').'%', 'amount' => -$discount];
            }
            $subtotal = round($gross - $discount, 2);
            $rate = $this->rules->vatRate();
            $vat = round($subtotal * $rate / 100, 2);
            $invoice = PlatformInvoice::create($more + [
                'number' => $this->number('INV'), 'business_id' => $sub->business_id, 'kind' => 'invoice', 'status' => 'open',
                'issued_on' => today(), 'due_on' => $due, 'seller' => $this->seller(), 'buyer' => $this->buyer($sub->business_id),
                'lines' => $lines, 'subtotal' => $subtotal, 'vat_rate' => $rate, 'vat' => $vat, 'total' => round($subtotal + $vat, 2), 'paid' => 0,
            ]);
            $this->useCredit($sub, $invoice);

            return $invoice;
        });
        $this->subscriptions->refresh($sub);
        DB::connection('central')->afterCommit(fn () => $this->mail($invoice->fresh(), 'issued'));

        return $invoice->fresh();
    }

    /** Numbers without gaps: taken inside the same transaction as the invoice. */
    private function number(string $prefix): string
    {
        $table = DB::connection('central')->table('platform_counters');
        $table->insertOrIgnore(['name' => $prefix, 'next' => 1]);
        $next = DB::connection('central')->table('platform_counters')->where('name', $prefix)->lockForUpdate()->value('next');
        DB::connection('central')->table('platform_counters')->where('name', $prefix)->update(['next' => $next + 1]);

        return $prefix.'-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    private function seller(): array
    {
        return collect(['company_name', 'company_address', 'company_email', 'company_phone', 'vat_number', 'currency', 'bank_name', 'bank_account_name', 'bank_account', 'bank_branch'])
            ->mapWithKeys(fn ($k) => [$k => $this->rules->detail($k)])->all();
    }

    private function buyer(string $businessId): array
    {
        $b = Business::find($businessId);

        return ['name' => $b?->name, 'contact' => $b?->contact_name, 'email' => $b?->contact_email, 'reference' => self::reference($businessId)];
    }

    /** What the shop types when it pays by transfer. */
    public static function reference(string $businessId): string
    {
        return 'SP'.strtoupper(substr($businessId, 1));
    }

    // ── Money in ─────────────────────────────────────────────────────────

    /** Oldest invoice first; what is left over is kept as credit. */
    public function pay(string $businessId, float $amount, string $method, array $more = []): PlatformPayment
    {
        if ($amount <= 0) {
            throw new RefusedException('A payment must be more than nothing.');
        }
        $sub = Subscription::where('business_id', $businessId)->firstOrFail();
        $payment = DB::connection('central')->transaction(function () use ($businessId, $amount, $method, $more, $sub) {
            $sub = Subscription::lockForUpdate()->findOrFail($sub->id);
            $left = round($amount, 2);
            $used = [];
            foreach (PlatformInvoice::where('business_id', $businessId)->where('kind', 'invoice')->where('status', 'open')->orderBy('due_on')->orderBy('id')->lockForUpdate()->get() as $invoice) {
                if ($left <= 0) {
                    break;
                }
                $part = min($left, $invoice->owing());
                $this->settle($invoice, $part);
                $used[$invoice->id] = $part;
                $left = round($left - $part, 2);
            }
            $sub->update(['credit' => round($sub->credit + $left, 2)]);

            return PlatformPayment::create($more + ['business_id' => $businessId, 'method' => $method, 'amount' => round($amount, 2), 'received_on' => today(), 'used_for' => $used]);
        });
        $this->subscriptions->refresh($sub->fresh());

        return $payment;
    }

    private function settle(PlatformInvoice $invoice, float $part): void
    {
        $paid = round($invoice->paid + $part, 2);
        $invoice->update(['paid' => $paid, 'status' => $paid >= $invoice->total ? 'paid' : 'open']);
    }

    private function useCredit(Subscription $sub, PlatformInvoice $invoice): void
    {
        $fresh = Subscription::lockForUpdate()->findOrFail($sub->id);
        $part = min($fresh->credit, $invoice->owing());
        if ($part > 0) {
            $this->settle($invoice, $part);
            $fresh->update(['credit' => round($fresh->credit - $part, 2)]);
        }
    }

    /** Undo an invoice with a credit note. What was already paid on it becomes credit for the next one. */
    public function credit(PlatformInvoice $invoice, string $reason): PlatformInvoice
    {
        $note = DB::connection('central')->transaction(function () use ($invoice, $reason) {
            $invoice = PlatformInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->kind !== 'invoice' || $invoice->status === 'credited') {
                throw new RefusedException('This invoice cannot be credited.');
            }
            $paid = $invoice->paid;
            $note = PlatformInvoice::create([
                'number' => $this->number('CRN'), 'business_id' => $invoice->business_id, 'kind' => 'credit', 'credits_id' => $invoice->id, 'status' => 'paid',
                'issued_on' => today(), 'due_on' => today(), 'period_from' => $invoice->period_from, 'period_to' => $invoice->period_to,
                'seller' => $this->seller(), 'buyer' => $invoice->buyer, 'lines' => $invoice->lines, 'subtotal' => $invoice->subtotal,
                'vat_rate' => $invoice->vat_rate, 'vat' => $invoice->vat, 'total' => $invoice->total, 'reason' => $reason,
            ]);
            $invoice->update(['status' => 'credited', 'cycle_key' => null, 'paid' => 0]);
            if ($paid > 0) {
                Subscription::where('business_id', $invoice->business_id)->increment('credit', $paid);
            }

            return $note;
        });
        if ($sub = Subscription::where('business_id', $invoice->business_id)->first()) {
            $this->subscriptions->refresh($sub);
        }

        return $note;
    }

    // ── Bank transfers ───────────────────────────────────────────────────

    /** @param iterable<array{date:string,description:string,amount:float}> $rows @return array{new:int,known:int} */
    public function loadStatement(iterable $rows): array
    {
        $count = ['new' => 0, 'known' => 0];
        $seen = [];
        $ids = Subscription::pluck('business_id')->mapWithKeys(fn ($id) => [self::reference($id) => $id]);
        foreach ($rows as $row) {
            if ($row['amount'] <= 0) {
                continue; // money going out
            }
            $base = "{$row['date']}|{$row['description']}|{$row['amount']}";
            $seen[$base] = ($seen[$base] ?? 0) + 1; // two equal payments on one day are two payments
            $print = hash('sha256', "{$base}|{$seen[$base]}");
            if (PlatformBankLine::where('fingerprint', $print)->exists()) {
                $count['known']++;

                continue;
            }
            $text = preg_replace('/[^A-Z0-9]/', '', strtoupper($row['description']));
            PlatformBankLine::create([
                'on_date' => $row['date'], 'description' => mb_substr($row['description'], 0, 255), 'amount' => $row['amount'], 'fingerprint' => $print,
                'suggested_business_id' => $ids->first(fn ($id, $ref) => str_contains($text, $ref)),
            ]);
            $count['new']++;
        }

        return $count;
    }

    public function useBankLine(PlatformBankLine $line, string $businessId): PlatformPayment
    {
        return DB::connection('central')->transaction(function () use ($line, $businessId) {
            $line = PlatformBankLine::lockForUpdate()->findOrFail($line->id);
            if ($line->status !== 'new') {
                throw new RefusedException('This line has been dealt with already.');
            }
            $line->update(['status' => 'used']);

            return $this->pay($businessId, $line->amount, 'transfer', ['bank_line_id' => $line->id, 'received_on' => $line->on_date, 'reference' => mb_substr($line->description, 0, 150)]);
        });
    }

    // ── Card ─────────────────────────────────────────────────────────────

    public function gateway(): ?PaymentGateway
    {
        $class = config('platform.gateway');

        return $class ? app($class) : null;
    }

    /** On the due day and on each retry day, once per day per invoice. The provider's message books the money. */
    private function tryCard(Subscription $sub): int
    {
        $gateway = $this->gateway();
        $card = $gateway ? PaymentMethod::where('business_id', $sub->business_id)->first() : null;
        if (! $card) {
            return 0;
        }
        $tries = 0;
        foreach (PlatformInvoice::where('business_id', $sub->business_id)->where('status', 'open')->where('kind', 'invoice')->get() as $invoice) {
            $late = (int) $invoice->due_on->diffInDays(today(), false);
            $key = 'card:'.today()->toDateString();
            if (! in_array($late, [0, ...$this->rules->days('retry_days', $sub)], true) || in_array($key, $invoice->sent ?? [], true)) {
                continue;
            }
            $invoice->update(['sent' => [...($invoice->sent ?? []), $key]]);
            $gateway->charge($card, $invoice, "{$invoice->number}:{$key}");
            $tries++;
        }

        return $tries;
    }

    // ── Mail and paper ───────────────────────────────────────────────────

    private function remind(Subscription $sub): int
    {
        $sent = 0;
        foreach (PlatformInvoice::where('business_id', $sub->business_id)->where('status', 'open')->where('kind', 'invoice')->get() as $invoice) {
            $left = (int) today()->diffInDays($invoice->due_on, false);
            $kind = match (true) {
                $left > 0 && in_array($left, $this->rules->days('remind_days', $sub), true) && $invoice->issued_on->lt(today()) => "before:{$left}",
                $left === -1 => 'late:1',
                $left === -$this->rules->int('limited_after_days', $sub) => 'limited',
                $left === -$this->rules->int('paused_after_days', $sub) => 'paused',
                default => null,
            };
            if ($kind && ! in_array($kind, $invoice->sent ?? [], true)) {
                $this->mail($invoice, $kind);
                $sent++;
            }
        }

        return $sent;
    }

    private function mail(PlatformInvoice $invoice, string $kind): void
    {
        $invoice->update(['sent' => [...($invoice->sent ?? []), $kind]]);
        $to = $invoice->buyer['email'] ?? null;
        if (! $to) {
            return;
        }
        $line = match (true) {
            $kind === 'issued' => 'Here is your SparesPro invoice.',
            str_starts_with($kind, 'before') => 'A friendly reminder: this invoice is due soon.',
            $kind === 'limited' => 'This invoice is still not paid. You can go on selling, but new orders and changes are stopped until it is paid.',
            $kind === 'paused' => 'This invoice is still not paid. Your shop is now paused: you can read, print and download everything. Paying opens it again at once.',
            default => 'We have not received this payment yet. Your shop goes on working as usual for now.',
        };
        try {
            $pdf = $this->pdf($invoice)->output();
            Mail::send('platform.mail', ['text' => $line, 'invoice' => $invoice], fn ($m) => $m->to($to)->subject("SparesPro invoice {$invoice->number}")
                ->attachData($pdf, "{$invoice->number}.pdf", ['mime' => 'application/pdf']));
        } catch (Throwable $e) {
            Log::error('platform.invoice_mail_failed', ['invoice' => $invoice->number, 'error' => $e->getMessage()]);
        }
    }

    public function pdf(PlatformInvoice $invoice): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('platform.invoice', ['invoice' => $invoice]);
    }
}
