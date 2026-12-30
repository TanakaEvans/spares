<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Services\CountryService;
use Illuminate\Database\Seeder;

/**
 * The first run makes the currency of the shop's country the base (all ledgers
 * post in it) and switches on the ones used there; the others are present but
 * off. A later run changes no choice of the shop. Idempotent.
 */
class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $currencies = [
            ['code' => 'ZAR', 'name' => 'South African Rand', 'symbol' => 'R', 'decimal_places' => 2],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2],
            ['code' => 'BWP', 'name' => 'Botswana Pula', 'symbol' => 'P', 'decimal_places' => 2],
            ['code' => 'MZN', 'name' => 'Mozambican Metical', 'symbol' => 'MT', 'decimal_places' => 2],
            ['code' => 'ZWG', 'name' => 'Zimbabwe Gold', 'symbol' => 'ZiG', 'decimal_places' => 2],
            ['code' => 'ZMW', 'name' => 'Zambian Kwacha', 'symbol' => 'K', 'decimal_places' => 2],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'decimal_places' => 2],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'decimal_places' => 2],
            ['code' => 'CNY', 'name' => 'Chinese Yuan', 'symbol' => '¥', 'decimal_places' => 2],
            ['code' => 'JPY', 'name' => 'Japanese Yen', 'symbol' => '¥', 'decimal_places' => 0],
        ];

        $countries = app(CountryService::class);
        $code = $countries->find((string) config('setup.company.country')) ?? 'ZW';
        $started = Currency::where('is_base', true)->exists();

        foreach ($currencies as $currency) {
            $row = Currency::firstOrNew(['code' => $currency['code']])->fill($currency);
            if (! $row->exists) {
                $row->is_base = ! $started && $currency['code'] === $countries->fact('currency', null, $code);
                $row->is_active = in_array($currency['code'], $countries->fact('currencies', [], $code), true);
            }
            $row->save();
        }
    }
}
