<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Shop not found — SparesPro</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; font-family: system-ui, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
        main { max-width: 460px; background: #fff; border-radius: 12px; padding: 32px; }
        h1 { font-size: 24px; margin: 0 0 12px; }
        p { font-size: 17px; line-height: 1.5; margin: 0 0 16px; }
        a { color: #c2410c; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <h1>We cannot find that shop</h1>
        <p>There is no shop at <strong>{{ $host }}</strong>. Check the spelling of the address.</p>
        <p><a href="{{ $home }}">Go to the SparesPro home page</a></p>
    </main>
</body>
</html>
