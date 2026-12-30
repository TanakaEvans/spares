<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>This shop is closed</title>
<style>body{font-family:system-ui,sans-serif;background:#f1f5f9;color:#0f172a;display:grid;place-items:center;min-height:100vh;margin:0}main{background:#fff;border-radius:12px;padding:32px;max-width:28rem;margin:16px}</style></head>
<body><main><h1 style="font-size:1.5rem;margin:0 0 12px">This shop is closed</h1><p>Please speak to the owner. The owner can sign in to download the data or to open the shop again.</p>
<form method="POST" action="{{ route('logout') }}">@csrf<button style="padding:10px 18px;font-size:1rem;border-radius:8px;border:1px solid #64748b;background:#fff">Sign out</button></form></main></body></html>
