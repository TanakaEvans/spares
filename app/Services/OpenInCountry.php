<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Currency;
use App\Models\GlJournal;
use App\Models\LabourCode;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Makes a new, empty shop one of its country: the currency of its books, the
 * other currencies it meets, and labour rates of the right size. Never after
 * the first posting: books cannot change their currency.
 */
class OpenInCountry
{
    /** The labour pack of a new shop is written in rand. */
    private const WRITTEN_IN = 'ZAR';

    public function __construct(private readonly CountryService $countries, private readonly SettingsService $settings) {}

    public function open(string $code): void
    {
        $pack = config('countries.packs')[$code] ?? throw new InvalidArgumentException("No country pack [{$code}].");
        if (GlJournal::exists()) {
            throw new InvalidArgumentException('The books have started: the country of a shop cannot be changed this way.');
        }
        DB::transaction(function () use ($pack) {
            Company::firstOrFail()->update(['country' => $pack['name'], 'currency' => $pack['currency']]);
            $before = Currency::where('is_base', true)->value('code');
            Currency::query()->update(['is_base' => false]);
            Currency::where('code', $pack['currency'])->firstOrFail()->update(['is_base' => true, 'is_active' => true]);
            Currency::whereIn('code', $pack['currencies'])->update(['is_active' => true]);

            if ($before === self::WRITTEN_IN && $pack['currency'] !== self::WRITTEN_IN) {
                LabourCode::query()->each(fn (LabourCode $l) => $l->update(['default_rate' => round((float) $l->default_rate * $pack['rand_is_about'])]));
            }
        });
        $this->countries->forget();
        $this->settings->flush();
        app(PayWayService::class)->startWith();
    }
}
