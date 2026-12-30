<?php

namespace App\Services;

use App\Exceptions\SettingLockedException;
use App\Models\Branch;
use App\Models\Setting;
use App\Platform\Models\Business;
use App\Platform\Models\PlatformSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The value of a setting: branch → business → what we set for all shops → the
 * starting value in the code. A platform setting on a shared server skips the
 * first two; a limit of ours holds whatever the shop chose.
 */
class SettingsService
{
    /** Changes in the console show in the shops within this many seconds. */
    private const OURS_FOR = 60;

    private const CACHE_KEY = 'settings.all';

    /** @var array<string, array>|null */
    private ?array $registry = null;

    /** @var array<string, array<int|string, string|null>>|null key => [branch_id|'global' => raw value] */
    private ?array $values = null;

    /** Which business the values in memory belong to. */
    private ?string $valuesOf = null;

    /** @var array<string, string|null>|null our own values: "setting.{key}" and "limit.{key}" */
    private ?array $ours = null;

    private int $oursUntil = 0;

    public function get(string $key, Branch|int|null $branch = null): mixed
    {
        return $this->resolve($key, $branch)['value'];
    }

    /** @return array{value:mixed, source:string} source: branch, business, country, platform, limit or default */
    public function resolve(string $key, Branch|int|null $branch = null): array
    {
        $definition = $this->definition($key);
        $type = $definition['type'];
        $branchId = $branch instanceof Branch ? $branch->id : $branch;
        $own = $this->isLocked($key) ? [] : ($this->loadValues()[$key] ?? []);

        if ($branchId !== null && ($definition['per_branch'] ?? false) && array_key_exists($branchId, $own)) {
            $found = ['value' => $this->cast($own[$branchId], $type), 'source' => 'branch'];
        } elseif (array_key_exists('global', $own)) {
            $found = ['value' => $this->cast($own['global'], $type), 'source' => 'business'];
        } elseif (($country = app(CountryService::class)->value($key)) !== null) {
            $found = ['value' => $this->cast($this->serialize($country, $type), $type), 'source' => 'country'];
        } elseif (($ours = $this->ours("setting.{$key}")) !== null) {
            $found = ['value' => $this->cast($ours, $type), 'source' => 'platform'];
        } else {
            $found = ['value' => $this->castDefault($definition), 'source' => 'default'];
        }

        $limit = $this->limit($key);

        return $limit !== null && ! $this->isWithin($key, $found['value'], $limit) ? ['value' => $limit, 'source' => 'limit'] : $found;
    }

    /** platform, country or business: who may change it */
    public function owner(string $key): string
    {
        return match (true) {
            in_array($key, config('settings_owners.platform', []), true) => 'platform',
            app(CountryService::class)->isLocked($key) => 'country',
            default => 'business',
        };
    }

    /** A shop cannot change the law of its country, nor, on a shared server, what is about the server. */
    public function isLocked(string $key): bool
    {
        $owner = $this->owner($key);

        return $owner === 'country' || ($owner === 'platform' && $this->isHosted());
    }

    /** The strictest value we allow, null = no limit. */
    public function limit(string $key): mixed
    {
        $ours = (config('settings_owners.limits')[$key] ?? null) ? $this->ours("limit.{$key}") : null;

        return $ours === null || $ours === '' ? null : $this->cast($ours, $this->definition($key)['type']);
    }

    /**
     * Persist a value. $branch null = global row.
     */
    public function set(string $key, mixed $value, Branch|int|null $branch = null, ?int $userId = null): void
    {
        $definition = $this->definition($key);
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        if ($branchId !== null && ! ($definition['per_branch'] ?? false)) {
            throw new InvalidArgumentException("Setting [{$key}] does not allow per-branch overrides.");
        }

        if ($this->isLocked($key)) {
            throw new SettingLockedException($key, $this->owner($key) === 'country'
                ? "{$definition['label']} follows the law of ".app(CountryService::class)->fact('name').' and changes by itself.'
                : "{$definition['label']} is set by SparesPro for all shops.");
        }

        $limit = $this->limit($key);
        if ($limit !== null && ! $this->isWithin($key, $this->cast($this->serialize($value, $definition['type']), $definition['type']), $limit)) {
            throw new SettingLockedException($key, $this->limitText($key, $limit));
        }

        $before = $this->get($key, $branchId);

        Setting::updateOrCreate(
            ['key' => $key, 'branch_id' => $branchId],
            ['value' => $this->serialize($value, $definition['type']), 'updated_by' => $userId]
        );

        $this->flush();

        // Rule 10: every configuration change is audited with before/after.
        app(AuditLogService::class)->record(
            'setting.changed', null,
            ['key' => $key, 'branch_id' => $branchId, 'value' => $before],
            ['key' => $key, 'branch_id' => $branchId, 'value' => $value],
            $definition['label'] ?? $key, $userId,
        );
    }

    /**
     * Save what somebody typed on a settings screen: every value is checked
     * against its own rules before anything is written.
     *
     * @param  list<string>|null  $only  the keys of this screen; null = every setting that has no screen of its own
     */
    public function save(array $values, Branch|int|null $branch, ?int $userId, ?array $only = null): int
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;
        foreach ($values as $key => $value) {
            $definition = $this->registry()[$key] ?? null;
            if ($definition === null || ($only === null ? ($definition['hidden'] ?? false) : ! in_array($key, $only, true))) {
                throw ValidationException::withMessages(["values.{$key}" => "Unknown setting [{$key}]."]);
            }
            if ($branchId !== null && ! ($definition['per_branch'] ?? false)) {
                throw ValidationException::withMessages(["values.{$key}" => "{$definition['label']} cannot be different per branch."]);
            }
            $check = validator(['value' => $value], ['value' => $definition['rules'] ?? []], [], ['value' => $definition['label']]);
            if ($check->fails()) {
                throw ValidationException::withMessages(["values.{$key}" => $check->errors()->first()]);
            }
        }

        return DB::transaction(function () use ($values, $branchId, $userId) {
            foreach ($values as $key => $value) {
                try {
                    $this->set($key, $value, $branchId, $userId);
                } catch (SettingLockedException $e) {
                    throw ValidationException::withMessages(["values.{$key}" => $e->userMessage()]);
                }
            }

            return count($values);
        });
    }

    /** Back to the starting value for the whole business; branches keep their own. */
    public function reset(string $key, ?int $userId = null): void
    {
        $definition = $this->definition($key);
        $before = $this->get($key);
        Setting::where('key', $key)->whereNull('branch_id')->delete();
        $this->flush();
        app(AuditLogService::class)->record('setting.changed', null, ['key' => $key, 'branch_id' => null, 'value' => $before],
            ['key' => $key, 'branch_id' => null, 'value' => $this->get($key)], $definition['label'], $userId);
    }

    /**
     * Remove a branch override so the branch falls back to the global value.
     */
    public function revertToGlobal(string $key, Branch|int $branch, ?int $userId = null): void
    {
        $definition = $this->definition($key);
        $branchId = $branch instanceof Branch ? $branch->id : $branch;
        $before = $this->get($key, $branchId);

        Setting::where('key', $key)->where('branch_id', $branchId)->delete();

        $this->flush();
        app(AuditLogService::class)->record('setting.changed', null, ['key' => $key, 'branch_id' => $branchId, 'value' => $before],
            ['key' => $key, 'branch_id' => $branchId, 'value' => $this->get($key, $branchId)], $definition['label'], $userId);
    }

    /**
     * Full registry with resolved values for the settings screen.
     * Each entry: definition + global_value + branch_value (+ is_overridden) for the given branch.
     */
    public function all(Branch|int|null $branch = null): array
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;
        $values = $this->loadValues();
        $out = [];

        foreach ($this->registry() as $key => $definition) {
            if (($definition['hidden'] ?? false) || in_array($key, config('settings_owners.without_effect', []), true)) {
                continue; // has its own screen, or does nothing yet
            }
            $forAll = $this->resolve($key);
            $here = $branchId === null ? $forAll : $this->resolve($key, $branchId);
            $limit = $this->limit($key);

            $entry = [
                'key' => $key,
                'label' => $definition['label'],
                'group' => $definition['group'],
                'type' => $definition['type'],
                'options' => $definition['options'] ?? null,
                'help' => $definition['help'] ?? null,
                'per_branch' => $definition['per_branch'] ?? false,
                'sensitive' => $definition['sensitive'] ?? false,
                'default' => $definition['default'],
                'global_value' => $forAll['value'],
                'value' => $here['value'],
                'source' => $here['source'],
                'locked' => $this->isLocked($key) || ($definition['readonly'] ?? false),
                'note' => $forAll['source'] === 'country' ? $this->countryNote($key) : null,
                'limit' => $limit === null ? null : $this->limitText($key, $limit),
                'is_overridden' => $branchId !== null && ($definition['per_branch'] ?? false) && array_key_exists($branchId, $values[$key] ?? []),
            ];

            $out[] = $entry;
        }

        $order = array_flip(config('settings_owners.order', []));
        usort($out, fn ($a, $b) => ($order[$a['group']] ?? 99) <=> ($order[$b['group']] ?? 99));

        return $out;
    }

    /**
     * For a settings screen of its own (email, printing, passwords).
     *
     * @param  list<string>  $keys
     */
    public function forScreen(array $keys): array
    {
        return array_map(function (string $key) {
            $d = $this->definition($key);
            $limit = $this->limit($key);

            return ['key' => $key, 'label' => $d['label'], 'type' => $d['type'], 'options' => $d['options'] ?? null, 'help' => $d['help'] ?? null,
                'value' => $this->get($key), 'locked' => $this->isLocked($key), 'limit' => $limit === null ? null : $this->limitText($key, $limit)];
        }, array_values(array_filter($keys, fn (string $key) => ! $this->isLocked($key) && ! in_array($key, config('settings_owners.without_effect', []), true))));
    }

    /** @return array<int, mixed> the value at each branch that has its own */
    public function branchValues(string $key): array
    {
        $type = $this->definition($key)['type'];

        return collect($this->loadValues()[$key] ?? [])->except('global')->map(fn (?string $raw) => $this->cast($raw, $type))->all();
    }

    public function definition(string $key): array
    {
        $registry = $this->registry();

        if (! array_key_exists($key, $registry)) {
            throw new InvalidArgumentException("Unknown setting key [{$key}].");
        }

        return $registry[$key];
    }

    public function registry(): array
    {
        return $this->registry ??= config('settings_registry', []);
    }

    public function flush(): void
    {
        $this->values = null;
        $this->ours = null;
        Cache::forget(self::CACHE_KEY);
    }

    private function isHosted(): bool
    {
        return tenant() instanceof Business;
    }

    private function ours(string $key): ?string
    {
        if (! $this->isHosted()) {
            return null;
        }
        if ($this->ours === null || now()->getTimestamp() >= $this->oursUntil) {
            $this->ours = PlatformSetting::where('key', 'like', 'setting.%')->orWhere('key', 'like', 'limit.%')->pluck('value', 'key')->all();
            $this->oursUntil = now()->getTimestamp() + self::OURS_FOR;
        }

        return $this->ours[$key] ?? null;
    }

    private function isWithin(string $key, mixed $value, mixed $limit): bool
    {
        return (config('settings_owners.limits')[$key] ?? null) === 'min'
            ? $value >= $limit
            : $value <= $limit && (float) $value > 0; // 0 means never, which is looser than any limit
    }

    /** 15.5 since 1 January 2026. Zimbabwe. From 1 July 2027: 16. */
    private function countryNote(string $key): string
    {
        $countries = app(CountryService::class);
        $today = today()->toDateString();
        [$past, $next] = collect($countries->changes($key))->partition(fn (array $c) => $c['from'] <= $today);
        $day = fn (array $c) => Carbon::parse($c['from'])->format('j F Y');
        $note = $countries->fact('name').($countries->isLocked($key) ? ", since {$day($past->last())}. Changes by itself with the law." : '.');

        return $note.($next->isEmpty() ? '' : " From {$day($next->first())}: {$next->first()['value']}.");
    }

    private function limitText(string $key, mixed $limit): string
    {
        return match (true) {
            is_bool($limit) => 'SparesPro requires this for all shops.',
            (config('settings_owners.limits')[$key] ?? null) === 'min' => "At least {$limit}, set by SparesPro for all shops.",
            default => "From 1 to {$limit}, set by SparesPro for all shops.",
        };
    }

    private function loadValues(): array
    {
        if ($this->valuesOf !== tenant()?->getTenantKey()) {
            $this->values = null;
            $this->valuesOf = tenant()?->getTenantKey();
        }
        if ($this->values !== null) {
            return $this->values;
        }

        return $this->values = Cache::remember(self::CACHE_KEY, 3600, function () {
            $map = [];
            foreach (Setting::all(['key', 'branch_id', 'value']) as $row) {
                $map[$row->key][$row->branch_id ?? 'global'] = $row->value;
            }

            return $map;
        });
    }

    private function castDefault(array $definition): mixed
    {
        return $this->cast($this->serialize($definition['default'], $definition['type']), $definition['type']);
    }

    public function cast(?string $raw, string $type): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($type) {
            'int' => (int) $raw,
            'decimal', 'percent', 'money' => (float) $raw,
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'flag' => $raw === '' ? null : $raw === '1', // null = not chosen
            'json' => json_decode($raw, true),
            default => $raw,
        };
    }

    public function serialize(mixed $value, string $type): string
    {
        return match ($type) {
            'bool' => $value ? '1' : '0',
            'flag' => $value === null ? '' : ($value ? '1' : '0'),
            'json' => json_encode($value),
            default => (string) $value,
        };
    }
}
