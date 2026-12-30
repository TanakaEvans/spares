<?php

namespace App\Services;

use App\Models\Company;
use App\Platform\Models\Business;
use App\Platform\Models\CountryValue;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * What the country of this shop gives it (config/countries.php, and on our shared
 * server what we agreed in the console). A value belongs to a day, so an old
 * invoice keeps the old rate and a new law starts by itself.
 */
class CountryService
{
    /** Changes in the console show in the shops within this many seconds. */
    private const OURS_FOR = 60;

    private ?string $code = null;

    private ?string $codeOf = null;

    /** @var array<string, array<string, list<array>>>|null agreed in the console: country → key → changes */
    private ?array $agreed = null;

    private int $agreedUntil = 0;

    /** ZW, ZA, or null when we have no pack for the country in Company details. */
    public function code(): ?string
    {
        $shop = tenant()?->getTenantKey() ?? 'one';
        if ($this->codeOf !== $shop) {
            $this->code = $this->find((string) Company::query()->value('country'));
            $this->codeOf = $shop;
        }

        return $this->code;
    }

    /** The company's country was changed, or a test began. */
    public function forget(): void
    {
        $this->codeOf = $this->agreed = null;
    }

    public function find(string $name): ?string
    {
        $name = mb_strtolower(trim($name));
        foreach (config('countries.packs') as $code => $pack) {
            if (in_array($name, array_map('mb_strtolower', [$code, $pack['name'], ...$pack['also']]), true)) {
                return $code;
            }
        }

        return null;
    }

    /** A fact without a date: timezone, currency, tax_office… */
    public function fact(string $name, mixed $otherwise = null, ?string $code = null): mixed
    {
        return config('countries.packs')[$code ?? $this->code()][$name] ?? $otherwise;
    }

    /** The value on a day (today when none is given), null when the country says nothing about it. */
    public function value(string $key, CarbonInterface|string|null $on = null, ?string $code = null): mixed
    {
        $day = ($on === null ? today() : Carbon::parse($on))->toDateString();

        return collect($this->changes($key, $code))->last(fn (array $c) => $c['from'] <= $day)['value'] ?? null;
    }

    public function isLocked(string $key): bool
    {
        return in_array($key, config('countries.locked'), true) && $this->value($key) !== null;
    }

    /**
     * Every value this country has had and will have, oldest first.
     *
     * @return list<array{from:string, value:mixed, source:string}>
     */
    public function changes(string $key, ?string $code = null): array
    {
        $code ??= $this->code();
        if ($code === null) {
            return [];
        }
        $changes = [];
        foreach ([...(config('countries.packs')[$code]['dated'][$key] ?? []), ...($this->agreed()[$code][$key] ?? [])] as $change) {
            $changes[$change['from']] = $change; // agreed for the same day replaces ours in the file
        }
        ksort($changes);

        return array_values($changes);
    }

    private function agreed(): array
    {
        if (! tenant() instanceof Business && ! config('tenancy.enabled')) {
            return []; // a shop on its own server has no register
        }
        if ($this->agreed === null || now()->getTimestamp() >= $this->agreedUntil) {
            $this->agreed = [];
            foreach (CountryValue::where('status', 'agreed')->orderBy('id')->get() as $v) {
                $type = config('settings_registry')[$v->key]['type'] ?? 'string';
                $this->agreed[$v->country][$v->key][] = ['from' => $v->starts_on->toDateString(), 'value' => app(SettingsService::class)->cast($v->value, $type), 'source' => $v->source];
            }
            $this->agreedUntil = now()->getTimestamp() + self::OURS_FOR;
        }

        return $this->agreed;
    }
}
