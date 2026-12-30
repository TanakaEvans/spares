<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $details['company_name'] }}</title>
    <style>
        :root { color-scheme: light; } * { box-sizing: border-box; }
        body { margin: 0; font: 17px/1.6 system-ui, "Segoe UI", sans-serif; color: #0f172a; background: #fff; }
        header, main, footer { max-width: 62rem; margin: 0 auto; padding: 1rem 1.25rem; }
        header { display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; align-items: center; } header .name { font-weight: 800; font-size: 1.25rem; margin-right: auto; }
        a { color: #b4410f; } header a { text-decoration: none; font-weight: 600; } h1 { font-size: clamp(1.9rem, 5vw, 2.8rem); line-height: 1.15; margin: 1.5rem 0 .75rem; max-width: 22ch; } h2 { margin: 2.5rem 0 .5rem; }
        .button { display: inline-block; background: #b4410f; color: #fff; border: 0; border-radius: .5rem; padding: .8rem 1.4rem; font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; } .button:hover { background: #8f320a; }
        .plans { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); } .plan { border: 1px solid #cbd5e1; border-radius: .75rem; padding: 1.25rem; } .price { font-size: 1.6rem; font-weight: 800; }
        label { display: block; font-weight: 600; margin-top: 1rem; } input:not([type=checkbox]):not([type=radio]), select { width: 100%; max-width: 30rem; padding: .7rem .8rem; font: inherit; border: 1px solid #64748b; border-radius: .5rem; display: block; }
        .error { color: #b91c1c; font-weight: 600; } .done { background: #ecfdf5; border: 1px solid #059669; border-radius: .5rem; padding: 1rem; } .small { color: #475569; font-size: .95rem; } .trap { position: absolute; left: -9999px; }
        footer { border-top: 1px solid #e2e8f0; margin-top: 3rem; color: #475569; } :focus-visible { outline: 3px solid #f97316; outline-offset: 2px; }
    </style>
</head>
<body>
<header><a class="name" href="{{ route('platform.home') }}">{{ $details['company_name'] }}</a><a href="{{ route('platform.home') }}#prices">Prices</a><a href="{{ route('platform.find') }}">Find my shop</a>@if($open)<a href="{{ route('platform.signup') }}">Try it free</a>@endif</header>
<main>@yield('content')</main>
<footer>{{ $details['company_name'] }} {{ $details['company_phone'] }} {{ $details['company_email'] }} · <a href="{{ route('platform.terms') }}">Terms</a> · <a href="{{ route('platform.privacy') }}">Privacy</a></footer>
</body>
</html>
