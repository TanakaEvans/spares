{{-- ZIMRA specification 7.2, chapter 10.4: Z report (closed day) or X report (day still open). --}}
@php($n = fn ($v) => number_format((float) $v, 2))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $f['title'] }} {{ $f['day'] }}</title>
    <style>@include('print.partials.slip-style')</style>
</head>
<body>
<div class="slip">
    <div class="center">
        <div class="b" style="font-size:12px;">{{ $f['seller']['name'] }}</div>
        <div>{{ $f['seller']['tin_label'] }}: {{ $f['seller']['tin'] }}</div>
        @if($f['seller']['vat'])<div>VAT No: {{ $f['seller']['vat'] }}</div>@endif
        @if($f['seller']['branch'])<div>{{ $f['seller']['branch'] }}</div>@endif
        <div>{{ $f['seller']['address'] }}</div>
        @if($f['seller']['email'])<div>{{ $f['seller']['email'] }}</div>@endif
        @if($f['seller']['phone'])<div>{{ $f['seller']['phone'] }}</div>@endif
        <div class="rule"></div>
        <div class="b" style="font-size:12px;">{{ $f['title'] }}</div>
        @if($f['test'])<div class="b">TEST ONLY</div>@endif
    </div>
    <div class="rule"></div>
    <div>Fiscal day No: {{ $f['day'] }}<br>Fiscal day opened: {{ $f['opened'] }}@if($f['closed'])<br>Fiscal day closed: {{ $f['closed'] }}@endif<br>Device Serial No: {{ $f['serial'] }}<br>Device Id: {{ $f['device'] }}</div>
    <div class="rule"></div>
    <div class="center b">Daily totals</div>
    @forelse($f['currencies'] as $code => $c)
        <div class="rule"></div>
        <div class="b">{{ $code }}</div>
        @foreach(['net' => ['Total net sales', 'Net', 'Total net amount'], 'vat' => ['Total taxes', 'Tax', 'Total tax amount'], 'gross' => ['Total gross sales', 'Total', 'Total gross amount']] as $what => $words)
            <div class="rule"></div>
            <table>
                <tr class="b"><td colspan="2">{{ $words[0] }}</td></tr>
                @foreach($c['taxes'] as $t)<tr><td>{{ $words[1] }}, {{ $t['name'] }}</td><td class="num">{{ $n($t[$what]) }}</td></tr>@endforeach
                <tr class="b"><td>{{ $words[2] }}</td><td class="num">{{ $n(array_sum(array_column($c['taxes'], $what))) }}</td></tr>
            </table>
        @endforeach
        <div class="rule"></div>
        <table>
            <tr class="b"><td>Documents</td><td class="num">Quantity</td><td class="num">Total amount</td></tr>
            <tr><td>Invoices</td><td class="num">{{ $c['invoices'][0] }}</td><td class="num">{{ $n($c['invoices'][1]) }}</td></tr>
            <tr><td>Credit notes</td><td class="num">{{ $c['returns'][0] }}</td><td class="num">{{ $n($c['returns'][1]) }}</td></tr>
            <tr><td>Debit notes</td><td class="num">0</td><td class="num">0.00</td></tr>
            <tr class="b"><td>Total documents</td><td class="num">{{ $c['invoices'][0] + $c['returns'][0] }}</td><td class="num">{{ $n($c['invoices'][1] + $c['returns'][1]) }}</td></tr>
        </table>
    @empty
        <div class="rule"></div><div class="center">Nothing was sold.</div>
    @endforelse
    <div class="rule"></div>
</div>
</body>
</html>
