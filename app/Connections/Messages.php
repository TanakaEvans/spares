<?php

namespace App\Connections;

use App\Exceptions\ConnectionRefusedException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\JobCard;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Companies;
use App\Services\FeatureService;
use App\Services\NotificationRouterService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Tells other programs what happened here (10.16). Nothing in here may ever stop or slow the work itself. */
class Messages
{
    private const AT_ONCE = 200;

    public function __construct(private readonly FeatureService $features, private readonly Companies $companies, private readonly Reach $reach) {}

    /** What we listen to. Called once when the program starts. */
    public static function listen(): void
    {
        $tell = fn (string $event, string $about, ?int $branch, callable $data) => app(self::class)->tell($event, $about, $branch, $data);
        $document = fn (SalesDocument $d, string $event) => $tell($event, "document:{$d->id}", $d->branch_id, fn () => Shapes::document(SalesDocument::findOrFail($d->id)));
        SalesDocument::created(fn (SalesDocument $d) => $d->document_type === 'order' ? $document($d, 'order.created') : null);
        SalesDocument::updated(fn (SalesDocument $d) => $d->gl_journal_id && $d->wasChanged('gl_journal_id') && in_array($d->document_type, ['invoice', 'credit_note'], true) ? $document($d, "{$d->document_type}.posted") : null);
        CustomerReceipt::created(fn (CustomerReceipt $r) => $tell('payment.received', "payment:{$r->id}", $r->branch_id, fn () => Shapes::payment(CustomerReceipt::findOrFail($r->id))));
        JobCard::updated(fn (JobCard $j) => $j->wasChanged('status') && $j->status === 'completed' ? $tell('job.completed', "job:{$j->id}", $j->branch_id, fn () => Shapes::job(JobCard::findOrFail($j->id))) : null);

        $customer = fn (Customer $c) => $tell('customer.changed', "customer:{$c->id}", null, fn () => Shapes::customer(Customer::findOrFail($c->id)));
        Customer::created($customer);
        Customer::updated($customer);
        $price = fn (PriceListItem $i) => $tell('price.changed', "price:{$i->id}", null, fn () => ['part_id' => $i->part_id, 'part_number' => $i->part?->part_number, 'price_list' => $i->priceList?->name, 'price_before_vat' => Shapes::money($i->fresh()?->price)]);
        PriceListItem::created($price);
        PriceListItem::updated($price);
        $stock = fn (StockLevel $l) => $l->wasRecentlyCreated || $l->wasChanged(['qty_on_hand', 'qty_reserved']) ? $tell('stock.changed', "stock:{$l->id}", $l->branch_id, function () use ($l) {
            $now = StockLevel::with('part:id,part_number', 'branch:id,code')->findOrFail($l->id);

            return ['part_id' => $now->part_id, 'part_number' => $now->part?->part_number, 'branch' => $now->branch?->code, 'on_hand' => (string) $now->qty_on_hand, 'kept_aside' => (string) $now->qty_reserved, 'free' => Shapes::money((float) $now->qty_on_hand - (float) $now->qty_reserved)];
        }) : null;
        StockLevel::created($stock);
        StockLevel::updated($stock);
    }

    /** @param callable():array $data asked for after everything is saved */
    public function tell(string $event, string $about, ?int $branch, callable $data): void
    {
        try {
            if (! $this->features->enabled('business.connections') || ($to = $this->who($event, $branch))->isEmpty()) {
                return;
            }
            DB::afterCommit(function () use ($event, $about, $branch, $data, $to) {
                try {
                    $what = $data();
                    foreach ($to as $hook) {
                        $this->write($hook, $event, $about, $branch, $what);
                    }
                } catch (Throwable $e) {
                    Log::error('connections.message_lost', ['event' => $event, 'about' => $about, 'error' => $e->getMessage()]);
                }
            });
        } catch (Throwable $e) {
            Log::error('connections.message_lost', ['event' => $event, 'about' => $about, 'error' => $e->getMessage()]);
        }
    }

    public function write(Webhook $hook, string $event, string $about, ?int $branch, array $what): WebhookDelivery
    {
        // The same thing changed again before the last message left: one message with how it is now.
        $waiting = str_ends_with($event, '.changed') ? WebhookDelivery::where(['webhook_id' => $hook->id, 'event' => $event, 'about' => $about, 'status' => 'waiting', 'tries' => 0])->first() : null;
        $uuid = $waiting?->uuid ?? (string) Str::uuid();
        $body = json_encode(['id' => $uuid, 'event' => $event, 'at' => now()->toIso8601String(), 'branch' => $branch ? Branch::whereKey($branch)->value('code') : null, 'data' => $what], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return WebhookDelivery::updateOrCreate(['uuid' => $uuid], ['webhook_id' => $hook->id, 'event' => $event, 'about' => $about, 'body' => $body, 'status' => 'waiting', 'next_at' => $waiting?->next_at ?? now()]);
    }

    /** Sends what is due. @return int how many arrived */
    public function send(): int
    {
        $n = 0;
        if (! $this->features->enabled('business.connections')) {
            return 0;
        }
        $slow = []; // an address that does not answer must not hold up the others
        foreach (WebhookDelivery::where('status', 'waiting')->where('next_at', '<=', now())->whereHas('webhook', fn ($q) => $q->where('is_active', true))->with('webhook')->orderBy('id')->limit(self::AT_ONCE)->get() as $d) {
            if (! isset($slow[$d->webhook_id])) {
                $this->one($d) ? $n++ : $slow[$d->webhook_id] = true;
            }
        }
        WebhookDelivery::where('status', '!=', 'waiting')->where('created_at', '<', now()->subDays((int) config('connections.keep_days')))->limit(5000)->delete();

        return $n;
    }

    /** One try. */
    public function one(WebhookDelivery $d): bool
    {
        $hook = $d->webhook;
        $time = now()->getTimestamp();
        $code = null;
        try {
            $to = $this->reach->url($hook->url);
            $answer = Http::withHeaders(['SparesPro-Event' => $d->event, 'SparesPro-Delivery' => $d->uuid, 'SparesPro-Signature' => "t={$time},v1=".self::sign($hook->secret, $time, $d->body)])
                ->withUserAgent('SparesPro')->withBody($d->body, 'application/json')->connectTimeout(5)->timeout(10)
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$to['host']}:{$to['port']}:".(str_contains($to['ip'], ':') ? "[{$to['ip']}]" : $to['ip'])]]])->post($hook->url);
            $code = $answer->status();
            $words = Str::limit(trim(strip_tags($answer->body())), 280);
        } catch (ConnectionRefusedException $e) {
            $words = $e->userMessage();
        } catch (ConnectionException) {
            $words = 'No answer.';
        }
        $ok = $code !== null && $code >= 200 && $code < 300;
        $wait = config('connections.retry_minutes')[$d->tries] ?? null;
        $d->update(['tries' => $d->tries + 1, 'answer_code' => $code, 'answer' => mb_scrub($words), 'sent_at' => $ok ? now() : null, 'status' => $ok ? 'sent' : ($wait ? 'waiting' : 'given_up'), 'next_at' => $ok || ! $wait ? null : now()->addMinutes($wait)]);
        if (! $ok && ! $wait) {
            app(NotificationRouterService::class)->fire('connections.failed', ['title' => "{$hook->name} does not answer", 'message' => 'A message about '.mb_strtolower(config('connections.events')[$d->event] ?? $d->event).' could not be delivered.', 'url' => route('my-business.connections.index')]);
        }

        return $ok;
    }

    public static function sign(string $secret, int $time, string $body): string
    {
        return hash_hmac('sha256', "{$time}.{$body}", $secret);
    }

    private function who(string $event, ?int $branch)
    {
        return Webhook::where('is_active', true)->get()->filter(fn (Webhook $h) => in_array($event, $h->events, true) && (! $h->company_id || $branch === null || $this->companies->idOf($branch) === $h->company_id));
    }
}
