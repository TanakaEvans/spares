<!DOCTYPE html>
<html lang="en-ZA" data-zone="{{ config('app.timezone') }}" data-price="{{ app(\App\Platform\Services\PlatformRules::class)->detail('currency') }}">
    <head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
        <title inertia>SparesPro console</title>
        @routes('console')
        @vite(['resources/css/app.css', 'resources/js/console.jsx'])
        @inertiaHead
    </head>
    <body class="font-sans">@inertia</body>
</html>
