<?php

namespace App\Services\Safety;

use App\Models\Customer;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Shows whether anybody changed or took out a line of "Who changed what" (10.17). Links are made a little after the
 * lines, so that no sale ever waits for another one to be written down.
 */
class AuditChain
{
    /** Kept outside the database: the end of the chain cannot be cut off without anybody noticing. */
    public const LAST = 'audit-chain.last';

    public const CUT = 'audit.end_missing';

    public const CHECKED = 'audit-chain.checked';

    private const START = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Puts the new lines on the chain. @return int how many */
    public function seal(): int
    {
        return Cache::lock('audit-chain:'.DB::connection()->getDatabaseName(), 600)->get(function () {
            $n = 0;
            if ($this->cut()) { // said in the record itself, so that it does not go away with the next link
                app(AuditLogService::class)->record(self::CUT, note: 'The end of the record was cut off, or a backup was put back');
                Log::warning('audit.end_missing', Cache::get(self::LAST));
            }
            $last = DB::table('audit_links')->orderByDesc('id')->first(['id', 'hash']);
            $hash = $last->hash ?? self::START;
            // A long piece of work may save a lower number later than a higher one: look back a little.
            $from = max(0, (int) DB::table('audit_links')->max('audit_log_id') - 5000);
            do {
                $rows = DB::table('audit_logs as a')->leftJoin('audit_links as l', 'l.audit_log_id', '=', 'a.id')->whereNull('l.id')->where('a.id', '>', $from)->orderBy('a.id')->limit(1000)->get('a.*');
                $new = [];
                foreach ($rows as $row) {
                    $content = self::content($row);
                    $hash = hash('sha256', "{$hash}|{$row->id}|{$content}");
                    $new[] = ['audit_log_id' => $row->id, 'content' => $content, 'hash' => $hash, 'made_at' => now()->toDateTimeString()];
                }
                DB::table('audit_links')->insert($new);
                $n += count($new);
            } while ($rows->count() === 1000);
            $newest = DB::table('audit_links')->orderByDesc('id')->first();
            if ($newest && ! $newest->seal && ! DB::table('audit_links')->whereNotNull('seal')->where('made_at', '>=', today()->toDateTimeString())->exists()) {
                DB::table('audit_links')->where('id', $newest->id)->update(['seal' => self::stamp($newest->id, $newest->hash), 'seal_key' => self::keyName()]);
            }

            $newest && Cache::forever(self::LAST, ['id' => $newest->id, 'hash' => $newest->hash]);

            return $n;
        }) ?: 0;
    }

    /** Goes along the whole chain. @return array{lines:int,wrong:list<string>,cleared:int,elsewhere:int} */
    public function check(): array
    {
        $wrong = [];
        $say = function (string $words) use (&$wrong) {
            count($wrong) < 20 && $wrong[] = $words;
        };
        [$lines, $cleared, $elsewhere, $hash, $before] = [0, 0, 0, self::START, 0];
        $until = $this->clearedUntil();
        $forgotten = DB::table('audit_logs')->where('action', 'customer.details_removed')->pluck('auditable_id')->flip();
        DB::table('audit_links')->orderBy('id')->chunkById(2000, function ($links) use (&$lines, &$cleared, &$elsewhere, &$hash, &$before, $until, $forgotten, $say) {
            $rows = DB::table('audit_logs')->whereIn('id', $links->pluck('audit_log_id'))->get()->keyBy('id');
            foreach ($links as $l) {
                $lines++;
                if ($before && $l->id !== $before + 1 && $hash !== null && hash('sha256', "{$hash}|{$l->audit_log_id}|{$l->content}") !== $l->hash) {
                    $say("Links between {$before} and {$l->id} are gone.");
                } elseif (hash('sha256', "{$hash}|{$l->audit_log_id}|{$l->content}") !== $l->hash) {
                    $say("Link {$l->id} does not fit the one before.");
                }
                [$hash, $before] = [$l->hash, $l->id];
                if ($l->seal && $l->seal_key !== self::keyName()) {
                    $elsewhere++;
                } elseif ($l->seal && ! hash_equals(self::stamp($l->id, $l->hash), $l->seal)) {
                    $say("The seal on link {$l->id} is not ours.");
                }
                $row = $rows[$l->audit_log_id] ?? null;
                if (! $row) {
                    $l->audit_log_id <= $until ? $cleared++ : $say("Line {$l->audit_log_id} was taken out.");
                } elseif (self::content($row) !== $l->content && ! ($row->auditable_type === Customer::class && $row->before === null && $row->after === null && $forgotten->has($row->auditable_id))) {
                    $say("Line {$l->audit_log_id} was changed.");
                }
            }
        });

        if ($this->cut()) {
            $say('The end of the chain was cut off or made anew.');
        }

        return ['lines' => $lines, 'wrong' => $wrong, 'cleared' => $cleared, 'elsewhere' => $elsewhere];
    }

    private function cut(): bool
    {
        $last = Cache::get(self::LAST);

        return $last && DB::table('audit_links')->where('id', $last['id'])->value('hash') !== $last['hash'];
    }

    /** When, in the last month, the end was found missing. */
    public function wasCut(): ?string
    {
        return DB::table('audit_logs')->where('action', self::CUT)->where('created_at', '>=', now()->subDays(30))->max('created_at');
    }

    /** For the System check: a short chain now, a long one from last night. */
    public function result(): ?array
    {
        return DB::table('audit_links')->count() <= 20000 ? $this->check() : Cache::get(self::CHECKED);
    }

    /** Lines that wait longer than they should: is the scheduler running? */
    public function late(): int
    {
        $last = (int) DB::table('audit_links')->max('audit_log_id');

        return DB::table('audit_logs')->where('id', '>', $last)->where('created_at', '<', now()->subHours(2))->count();
    }

    /** Up to which line the owner's own rule cleared the old ones. */
    private function clearedUntil(): int
    {
        $last = DB::table('audit_logs')->where('action', 'audit.cleared')->orderByDesc('id')->value('after');

        return (int) (json_decode((string) $last, true)['until'] ?? 0);
    }

    private static function content(object $row): string
    {
        return hash('sha256', json_encode([(int) $row->id, $row->user_id === null ? null : (int) $row->user_id, $row->action, $row->auditable_type, $row->auditable_id === null ? null : (int) $row->auditable_id, $row->label, self::sorted($row->before), self::sorted($row->after), $row->note, $row->ip, substr((string) $row->created_at, 0, 19)]));
    }

    /** The same whatever way a database writes JSON down. */
    private static function sorted(?string $json): mixed
    {
        $value = $json === null ? null : json_decode($json, true);
        $sort = function (&$v) use (&$sort) {
            if (is_array($v)) {
                array_is_list($v) || ksort($v);
                array_walk($v, $sort);
            }
        };
        $sort($value);

        return $value;
    }

    private static function stamp(int $id, string $hash): string
    {
        return hash_hmac('sha256', "audit-chain|{$id}|{$hash}", (string) config('app.key'));
    }

    private static function keyName(): string
    {
        return substr(hash('sha256', 'audit-chain|'.config('app.key')), 0, 8);
    }
}
