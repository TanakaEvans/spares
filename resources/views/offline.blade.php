<!DOCTYPE html>
<html @include('partials.place')>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>Sell without internet</title>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/offline.jsx'])
    </head>
    <body class="font-sans"><div id="till"></div></body>
</html>
