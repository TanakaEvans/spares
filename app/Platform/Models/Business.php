<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant;

/**
 * One customer of ours, with its own database, files and signing key. Lives in
 * the central database (docs/product/10-saas-architecture.md).
 */
class Business extends Tenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    protected $table = 'businesses';

    protected $casts = [
        'signing_key' => 'encrypted',
        'tenancy_db_password' => 'encrypted',
        'last_backup_at' => 'datetime',
        'shut_until' => 'datetime',
        'practised_at' => 'datetime',
        'wave' => 'integer',
        'is_copy' => 'boolean',
        'copied_at' => 'datetime',
        'update_day' => 'integer',
        'update_hour' => 'integer',
        'service_since' => 'date:Y-m-d',
        'moved_from' => 'array',
    ];

    protected $hidden = ['signing_key', 'tenancy_db_password', 'data'];

    // We choose the id ourselves; the package would otherwise put a row number in its place.
    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'slug', 'status', 'wave', 'database_server_id', 'release', 'signing_key', 'contact_name',
            'contact_email', 'contact_phone', 'last_backup_at', 'last_health', 'practice_of', 'shut_until', 'practised_at', 'is_copy', 'copied_at', 'update_day', 'update_hour',
            'service_percent', 'service_answer_hours', 'service_since', 'moved_from', 'created_at', 'updated_at'];
    }

    public static function newId(): string
    {
        do {
            $id = 'b'.Str::lower(Str::random(9));
        } while (static::query()->whereKey($id)->exists());

        return $id;
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(DatabaseServer::class, 'database_server_id');
    }

    public function primaryDomain(): ?string
    {
        return $this->domains()->orderByDesc('is_primary')->orderBy('id')->value('domain');
    }

    public function url(string $path = '/'): string
    {
        $base = parse_url((string) config('app.url'));

        return ($base['scheme'] ?? 'https').'://'.$this->primaryDomain().(isset($base['port']) ? ':'.$base['port'] : '').'/'.ltrim($path, '/');
    }

    /** Nobody may work while the database is changed or put back. Opens by itself if the work dies. */
    public function shut(int $minutes = 20): void
    {
        $this->update(['shut_until' => now()->addMinutes($minutes)]);
        if (! app()->runningUnitTests()) {
            sleep(2); // whoever is in the middle of a sale finishes it
        }
    }

    public function openAgain(): void
    {
        $this->update(['shut_until' => null]);
    }

    /** Is this the time this customer chose for updates? Two hours from the chosen one. */
    public function wantsUpdateNow(): bool
    {
        $now = now();

        return $this->update_hour !== null && ($now->hour - $this->update_hour + 24) % 24 < 2
            && ($this->update_day === null || $now->copy()->subHours($now->hour < $this->update_hour ? 24 : 0)->isoWeekday() === $this->update_day);
    }

    /** Run something as this business and always come back to where we were. */
    public function within(callable $work): mixed
    {
        $previous = tenant();
        tenancy()->initialize($this);
        try {
            return $work($this);
        } finally {
            while (DB::transactionLevel() > 0 && ! app()->runningUnitTests()) {
                DB::rollBack();
            }
            $previous ? tenancy()->initialize($previous) : tenancy()->end();
        }
    }
}
