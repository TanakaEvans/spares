<?php

namespace App\Services;

use App\Exceptions\SendException;
use App\Mail\DocumentMail;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\DocumentSend;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sending a paper to a customer or supplier (docs/modules/02-sales-pos/2.14).
 * WhatsApp opens on the person's own phone or computer; only an email is sent from here.
 */
class DocumentSender
{
    private const TEXTS = ['invoice' => 'comms.text_invoice', 'quote' => 'comms.text_quote', 'credit' => 'comms.text_credit', 'statement' => 'comms.text_statement', 'order' => 'comms.text_order'];

    public function __construct(
        private readonly DocumentPaper $paper,
        private readonly SettingsService $settings,
        private readonly DocumentIdentityService $identity,
        private readonly CurrencyService $currency,
        private readonly ReminderService $messages,
    ) {}

    /** Can somebody outside the shop open an address of this system? */
    public function linksWork(): bool
    {
        return tenant() !== null || (bool) $this->settings->get('comms.links_outside');
    }

    public function to(string $kind, Model $of): Customer|Supplier|null
    {
        return match ($kind) {
            'statement' => $of, 'order' => $of->supplier, 'estimate' => $of->jobCard->customer, default => $of->customer,
        };
    }

    /** The message as it starts, before the person changes it. */
    public function text(string $kind, Model $of): string
    {
        if ($kind === 'estimate') {
            return app(EstimateService::class)->message($of);
        }
        $to = $this->to($kind, $of);
        $who = $this->identity->for($of->branch_id ?? null);
        $owed = match ($kind) {
            'statement' => $of->arBalance(),
            'invoice' => $to && ! $to->is_walk_in ? (float) (collect(app(ArReceiptService::class)->openInvoices($to))->firstWhere('id', $of->id)['outstanding'] ?? 0) : 0.0,
            default => 0.0,
        };
        $bank = $owed > 0.005 && ! empty($who['bank_account_number']) ? ' Bank details: '.collect([$who['bank_name'] ?? null, $who['bank_account_name'] ?? null, "Account {$who['bank_account_number']}", ! empty($who['bank_branch_code']) ? "Branch {$who['bank_branch_code']}" : null])->filter()->join(', ').'.' : '';
        $merge = [
            '{name}' => $to === null || ($to->is_walk_in ?? false) ? '' : $to->name,
            '{number}' => $kind === 'statement' ? '' : $this->paper->number($kind, $of),
            '{date}' => ($kind === 'statement' ? today() : ($kind === 'order' ? $of->order_date : $of->document_date))?->format('j F Y') ?? '',
            '{amount}' => $kind === 'order' ? '' : $this->currency->say($kind === 'statement' ? $owed : (float) $of->total_incl),
            '{owed}' => $owed > 0.005 ? 'Still to pay: '.$this->currency->say($owed).'.'.$bank : '',
            '{business}' => ($who['trading_name'] ?? null) ?: ($who['name'] ?? ''),
        ];

        return trim(preg_replace(['/ +([,.])/', '/[ \t]{2,}/'], ['$1', ' '], strtr((string) $this->settings->get(self::TEXTS[$kind], $of->branch_id ?? null), $merge)));
    }

    /** @return array{send: DocumentSend, whatsapp: ?string, text: string} */
    public function send(string $kind, Model $of, string $channel, ?string $address, string $text, User $by): array
    {
        $to = $this->to($kind, $of);
        $number = $this->paper->number($kind, $of);
        $token = $channel !== 'email' && $this->linksWork() ? Str::random(32) : null;
        $full = $token ? $text."\n\n".route('papers.show', $token) : $text;
        $link = null;
        if ($channel === 'whatsapp' && ! $link = $this->messages->whatsapp($address, $full)) {
            throw new SendException('This is not a number that works with WhatsApp. Type the cell number.');
        }
        if ($channel === 'email' && ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new SendException('This is not an email address.');
        }

        $send = DB::transaction(function () use ($kind, $of, $channel, $address, $text, $by, $to, $number, $token) {
            if ($kind === 'estimate' && in_array($of->status, ['draft', 'sent'], true)) {
                app(EstimateService::class)->sent($of, $channel === 'whatsapp' ? 'whatsapp' : 'print');
            }
            $stranger = ! $to || ($to->is_walk_in ?? false);
            $send = DocumentSend::create([
                'kind' => $kind, 'document_id' => $of->id, 'number' => $number, 'channel' => $channel, 'body' => $text, 'user_id' => $by->id,
                'customer_id' => $to instanceof Customer ? $to->id : null, 'supplier_id' => $to instanceof Supplier ? $to->id : null,
                // Of somebody we do not know we keep only enough to recognise the number.
                'sent_to' => $channel === 'copy' ? null : ($stranger ? '…'.mb_substr((string) $address, -4) : $address),
                'token' => $token, 'expires_at' => $token ? now()->addDays((int) $this->settings->get('comms.link_days')) : null,
            ]);
            if ($to instanceof Customer && ! $stranger) {
                CustomerNote::create(['customer_id' => $to->id, 'user_id' => $by->id, 'channel' => $channel, 'subject' => DocumentPaper::KINDS[$kind][0].($kind === 'statement' ? '' : " {$number}").' sent', 'body' => $text]);
            }

            return $send;
        });
        if ($channel === 'email') {
            $who = $this->identity->for($of->branch_id ?? null);
            $title = DocumentPaper::KINDS[$kind][0].($kind === 'statement' ? '' : " {$number}");
            Mail::to($address)->queue(new DocumentMail($title.' — '.(($who['trading_name'] ?? null) ?: ($who['name'] ?? '')), $title, $text, $who, base64_encode($this->paper->pdf($kind, $of)->output()), "{$number}.pdf"));
        }

        return ['send' => $send, 'whatsapp' => $link, 'text' => $full];
    }

    public function stop(DocumentSend $send): void
    {
        $send->update(['token' => null]);
    }
}
