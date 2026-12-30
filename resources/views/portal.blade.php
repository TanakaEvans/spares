<!DOCTYPE html>
<html @include('partials.place')>
    <head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
        <title inertia>{{ config('app.name') }}</title>
        @routes('portal')
        @vite(['resources/css/app.css', 'resources/js/portal.jsx'])
        @inertiaHead
    </head>
    <body class="font-sans">@inertia</body>
</html>
