<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ? "{$title}, {$company}" : $company }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #f1f5f9; color: #0f172a; font-size: 18px; line-height: 1.5; }
        main { max-width: 480px; margin: 0 auto; padding: 32px 16px; }
        .card { background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 24px; }
        h1 { margin: 4px 0 20px; font-size: 26px; line-height: 1.25; overflow-wrap: anywhere; }
        p { margin: 0 0 12px; }
        .shop { font-weight: 600; }
        a.open { display: block; padding: 16px; border-radius: 10px; background: #c2410c; color: #fff; text-align: center; font-weight: 600; text-decoration: none; }
        a.open:focus-visible { outline: 3px solid #0f172a; outline-offset: 3px; }
        .small { margin: 16px 0 0; font-size: 16px; color: #334155; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <p class="shop">{{ $company }}</p>
        @if ($title)
            <h1>{{ $title }}</h1>
            <a class="open" href="{{ route('papers.pdf', $token) }}">Open the document</a>
            <p class="small">This link works until {{ $until->format('j F Y') }}. Save the document if you want to keep it.</p>
        @else
            <h1>This link does not work any more</h1>
            <p>Ask the shop to send the document again.</p>
        @endif
        @if ($phone)<p class="small">Questions? Call {{ $phone }}</p>@endif
    </div>
</main>
</body>
</html>
