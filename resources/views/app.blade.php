<!DOCTYPE html>
<html @include('partials.place')>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'System Management') }}</title>

        <!-- Ziggy Routes -->
        @routes

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])
        @inertiaHead
    </head>
    <body class="font-sans">
        @inertia
    </body>
</html>
