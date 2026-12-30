<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Reports for the accountant</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 13px; margin: 0 0 8px; }
        .page { page-break-before: always; }
        .muted { color: #475569; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0 16px; }
        th, td { padding: 4px 5px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        th { background: #f1f5f9; }
        .n { text-align: right; white-space: nowrap; }
        .t td { font-weight: bold; border-top: 1px solid #0f172a; }
    </style>
</head>
<body>
@php
    $m = fn ($v) => ($v < 0 ? '-' : '').number_format(abs($v), 2, '.', ' ');
    $d = fn ($v) => \Illuminate\Support\Carbon::parse($v)->format('j M Y');
    $time = $d($from).' to '.$d($to);
@endphp
<h1>{{ $identity['trading_name'] ?: $identity['name'] }}</h1>
<p class="muted">Reports for the accountant, {{ $time }}. Made {{ now()->format('j M Y H:i') }}. All amounts in {{ app(\App\Services\CurrencyService::class)->base()->code }}.</p>

<h2>Profit and loss, {{ $time }}</h2>
<table>
    @foreach ([['Income', $profit['revenue'], $profit['total_revenue']], ['Costs', $profit['expenses'], $profit['total_expense']]] as [$name, $rows, $total])
        <tr><th colspan="2">{{ $name }}</th><th class="n"></th></tr>
        @foreach ($rows as $r)<tr><td>{{ $r['account_code'] }}</td><td>{{ $r['name'] }}</td><td class="n">{{ $m($r['amount']) }}</td></tr>@endforeach
        <tr class="t"><td colspan="2">{{ $name }} together</td><td class="n">{{ $m($total) }}</td></tr>
    @endforeach
    <tr class="t"><td colspan="2">{{ $profit['net_profit'] < 0 ? 'Loss' : 'Profit' }}</td><td class="n">{{ $m($profit['net_profit']) }}</td></tr>
</table>

<h2 class="page">Balance sheet, {{ $d($to) }}</h2>
<table>
    @foreach ([['Assets', $balance['assets'], $balance['total_assets']], ['Liabilities', $balance['liabilities'], $balance['total_liabilities']], ['Equity', $balance['equity'], $balance['total_equity']]] as [$name, $rows, $total])
        <tr><th colspan="2">{{ $name }}</th><th class="n"></th></tr>
        @foreach ($rows as $r)<tr><td>{{ $r['account_code'] }}</td><td>{{ $r['name'] }}</td><td class="n">{{ $m($r['amount']) }}</td></tr>@endforeach
        @if ($name === 'Equity')<tr><td></td><td>Profit up to now</td><td class="n">{{ $m($balance['retained_current_year']) }}</td></tr>@endif
        <tr class="t"><td colspan="2">{{ $name }} together</td><td class="n">{{ $m($total) }}</td></tr>
    @endforeach
</table>

<h2 class="page">Trial balance, {{ $d($to) }}</h2>
<table>
    <tr><th>Account</th><th>Name</th><th class="n">Debit</th><th class="n">Credit</th></tr>
    @foreach ($trial['rows'] as $r)<tr><td>{{ $r['account_code'] }}</td><td>{{ $r['name'] }}</td><td class="n">{{ $r['debit'] ? $m($r['debit']) : '' }}</td><td class="n">{{ $r['credit'] ? $m($r['credit']) : '' }}</td></tr>@endforeach
    <tr class="t"><td colspan="2">Total</td><td class="n">{{ $m($trial['total_debit']) }}</td><td class="n">{{ $m($trial['total_credit']) }}</td></tr>
</table>

@if ($vat)
    <h2 class="page">VAT, {{ $time }}</h2>
    <table>
        <tr><th>What</th><th class="n">Rate</th><th class="n">Before VAT</th><th class="n">VAT</th></tr>
        @foreach ($vat['sales'] as $s)<tr><td>Sales, {{ $s['type'] }}</td><td class="n">{{ (float) $s['rate'] }}%</td><td class="n">{{ $m($s['excl']) }}</td><td class="n">{{ $m($s['vat']) }}</td></tr>@endforeach
        <tr><td>Other VAT on sales</td><td></td><td></td><td class="n">{{ $m($vat['other_output']) }}</td></tr>
        <tr><td>VAT on what we bought</td><td></td><td></td><td class="n">{{ $m(-$vat['input_vat']) }}</td></tr>
        <tr class="t"><td colspan="3">{{ $vat['net_payable'] < 0 ? 'To get back' : 'To pay' }}</td><td class="n">{{ $m(abs($vat['net_payable'])) }}</td></tr>
    </table>
@endif

@foreach ([['Who owes us', $owed], ['Whom we owe', $owing]] as [$name, $aged])
    <h2 class="page">{{ $name }}, {{ $d($to) }}</h2>
    <p class="muted">Payments count for the oldest invoice first. Late is counted from the day it had to be paid.</p>
    <table>
        <tr><th>Number</th><th>Name</th><th class="n">Not due yet</th><th class="n">1-30 days</th><th class="n">31-60 days</th><th class="n">Over 60 days</th><th class="n">Total</th></tr>
        @forelse ($aged['rows'] as $r)<tr><td>{{ $r['number'] }}</td><td>{{ $r['name'] }}</td>@foreach (['current', 'b30', 'b60', 'b90', 'total'] as $k)<td class="n">{{ $m($r[$k]) }}</td>@endforeach</tr>
        @empty<tr><td colspan="7">Nobody.</td></tr>@endforelse
        <tr class="t"><td colspan="2">Total</td>@foreach ($aged['totals'] as $v)<td class="n">{{ $m($v) }}</td>@endforeach</tr>
    </table>
@endforeach
</body>
</html>
