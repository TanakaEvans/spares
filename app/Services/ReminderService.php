<?php

namespace App\Services;

use App\Mail\DocumentMail;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/** Asking for money in a friendly, firm or final way. A person always sends it; WhatsApp opens on their own phone. */
class ReminderService
{
    public const TONES = ['friendly' => 'Friendly', 'firm' => 'Firm', 'final' => 'Last reminder'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly DocumentIdentityService $identity,
        private readonly CurrencyService $currency,
        private readonly OwedToUsService $owed,
        private readonly StatementService $statements,
    ) {}

    /** @return array<string, string> tone => the finished text */
    public function texts(Customer $customer): array
    {
        $row = $this->owed->rows(app(Companies::class)->branchesOnScreen())->firstWhere('customer_id', $customer->id);
        $identity = $this->identity->for(app(BranchContext::class)->currentOrNull());
        $bank = collect([$identity['bank_name'] ?? null, $identity['bank_account_name'] ?? null,
            ! empty($identity['bank_account_number']) ? "Account {$identity['bank_account_number']}" : null, ! empty($identity['bank_branch_code']) ? "Branch {$identity['bank_branch_code']}" : null])->filter()->join(', ');
        $merge = [
            '{name}' => $customer->name,
            '{amount}' => $this->currency->say((float) ($row['total'] ?? 0)),
            '{late}' => $this->currency->say((float) ($row['late'] ?? 0)),
            '{days}' => (string) ($row['days_late'] ?? 0),
            '{invoice}' => $row['oldest'] ?? '',
            '{business}' => $this->shop($identity),
            '{bank}' => $bank !== '' ? "Bank details: {$bank}." : '',
        ];

        return collect(self::TONES)->map(fn ($_, string $tone) => trim(preg_replace('/ {2,}/', ' ', strtr((string) $this->settings->get("money.reminder_{$tone}"), $merge))))->all();
    }

    /** A WhatsApp link that works from any phone; null without a usable number. */
    public function whatsapp(?string $phone, string $text): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = $this->settings->get('money.phone_country_code').substr($digits, 1);
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? "https://wa.me/{$digits}?text=".rawurlencode($text) : null;
    }

    /** Write down that we asked; by email it is also sent. */
    public function sent(Customer $customer, string $channel, string $tone, string $text, User $by): void
    {
        if ($channel === 'email') {
            $this->email($customer, 'Your account', $text);
        }
        CustomerNote::create(['customer_id' => $customer->id, 'user_id' => $by->id, 'channel' => $channel, 'subject' => 'Reminder to pay ('.mb_strtolower(self::TONES[$tone]).')', 'body' => $text]);
    }

    /** One statement to everybody who owes and has an email address. @return array{sent:int,others:list<array{id:int,name:string,phone:?string}>} */
    public function statementsToAll(User $by, int|array|null $branch = null): array
    {
        $sent = 0;
        $others = [];
        $rows = $this->owed->rows($branch)->reject(fn ($r) => Customer::whereKey($r['customer_id'])->whereNotNull('sister_company_id')->exists())->values();
        foreach ($rows as $i => $row) {
            Background::step($i, $rows->count());
            $customer = Customer::find($row['customer_id']);
            if (! $customer->email) {
                $others[] = ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone];

                continue;
            }
            $this->email($customer, 'Your statement', "Dear {$customer->name}, here is your statement of ".now()->format('j F Y').'. Thank you for your business.', $this->statements->pdf($customer)->output(), "statement-{$customer->customer_number}.pdf");
            CustomerNote::create(['customer_id' => $customer->id, 'user_id' => $by->id, 'channel' => 'email', 'subject' => 'Statement sent']);
            $sent++;
        }

        return ['sent' => $sent, 'others' => $others];
    }

    private function email(Customer $customer, string $subject, string $text, ?string $pdf = null, ?string $name = null): void
    {
        $identity = $this->identity->for(app(BranchContext::class)->currentOrNull());
        Mail::to($customer->email)->queue(new DocumentMail("{$subject} — ".$this->shop($identity), $subject, $text, $identity, $pdf === null ? null : base64_encode($pdf), $name));
    }

    private function shop(array $identity): string
    {
        return ($identity['trading_name'] ?? null) ?: ($identity['name'] ?? null) ?: config('app.name');
    }
}
