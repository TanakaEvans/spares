@php
    // What resources/js/lib/local.js reads: how this shop's country writes numbers and dates.
    $place = app(\App\Services\CountryService::class);
    $here = $place->code() ?? $place->find((string) config('setup.company.country')) ?? 'ZW';
@endphp
lang="{{ $place->fact('number_locale', 'en-ZW', $here) }}" data-zone="{{ config('app.timezone') }}" data-country="{{ $place->fact('name', '', $here) }}" data-tax-office="{{ $place->fact('tax_office', '', $here) }}" data-vat-on="{{ $place->fact('vat_on', 'line', $here) }}" data-symbol="{{ \App\Models\Currency::where('is_base', true)->value('symbol') ?? $place->fact('currency_symbol', '', $here) }}"
