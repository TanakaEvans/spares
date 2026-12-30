{{-- ZIMRA specification 7.2, chapter 10.1: receipt paper. $f from FiscalPaper::receipt(). --}}
@php($n = fn ($v) => number_format((float) $v, 2, '.', ''))
@php($q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $f['reference'] }}</title>
    <style>@include('print.partials.slip-style')</style>
</head>
<body>
@for($copy = 1; $copy <= ($copies ?? 1); $copy++)
<div class="slip" @if($copy > 1) style="page-break-before: always" @endif>
    <div class="center">
        <div class="b" style="font-size:12px;">{{ $f['seller']['name'] }}</div>
        <div>{{ $f['seller']['tin_label'] }}: {{ $f['seller']['tin'] }}</div>
        @if($f['seller']['vat'])<div>VAT No: {{ $f['seller']['vat'] }}</div>@endif
        @if($f['seller']['branch'])<div>{{ $f['seller']['branch'] }}</div>@endif
        <div>{{ $f['seller']['address'] }}</div>
        @if($f['seller']['email'])<div>{{ $f['seller']['email'] }}</div>@endif
        @if($f['seller']['phone'])<div>{{ $f['seller']['phone'] }}</div>@endif
    </div>
    <div class="rule"></div>
    <div class="title">{{ $f['title'] }}</div>
    @if($f['test'])<div class="center b">{{ $f['test'] }}</div>@endif
    <div class="rule"></div>
    @if($f['buyer'])
        <div class="center"><span class="b">Buyer</span><br>{{ $f['buyer']['name'] }}<br>{{ $f['seller']['tin_label'] }}: {{ $f['buyer']['tin'] }}@if($f['buyer']['vat'])<br>VAT: {{ $f['buyer']['vat'] }}@endif</div>
        <div class="rule"></div>
    @endif
    <table>
        <tr><td>Invoice No: {{ $f['number'] }}</td><td class="num">Fiscal day No: {{ $f['day'] }}</td></tr>
        <tr><td colspan="2">Customer reference No: {{ $f['reference'] }}</td></tr>
        <tr><td colspan="2">Device Serial No: {{ $f['serial'] }}</td></tr>
        <tr><td colspan="2">Device ID: {{ $f['device'] }}</td></tr>
        <tr><td colspan="2">Date: {{ $f['at'] }}</td></tr>
        @if($cashier ?? null)<tr><td colspan="2">Cashier: {{ $cashier }}</td></tr>@endif
    </table>
    <div class="rule"></div>
    @if($f['original'])
        <div class="center b">CREDITED INVOICE</div>
        <div>Device Serial No: {{ $f['original']['serial'] }}<br>Invoice No: {{ $f['original']['number'] }} &nbsp; Date: {{ $f['original']['at'] }}<br>Customer reference No: {{ $f['original']['reference'] }}</div>
        <div class="rule"></div>
    @endif
    <table>
        <tr class="b"><td>Description</td><td class="num">Amount</td></tr>
        @foreach($f['lines'] as $l)
            @if($l['qty'] == 1)
                <tr><td>{{ $l['name'] }}</td><td class="num">{{ $n($l['total']) }} {{ $l['rate'] }}</td></tr>
            @else
                <tr><td colspan="2">{{ $l['name'] }}</td></tr>
                <tr><td>{{ $q($l['qty']) }} each @ {{ $n($l['price']) }}</td><td class="num">{{ $n($l['total']) }} {{ $l['rate'] }}</td></tr>
            @endif
        @endforeach
    </table>
    <div class="rule"></div>
    <table>
        <tr class="b" style="font-size:12px;"><td>Total {{ $f['currency'] }}</td><td class="num">{{ $n($f['total']) }}</td></tr>
        @foreach($f['payments'] as $p)<tr><td>{{ $f['currency'] }} {{ $p['name'] }}</td><td class="num">{{ $n($p['amount']) }}</td></tr>@endforeach
    </table>
    @if($doc ?? null) @include('print.partials.fiscal-extra') @endif
    <div class="rule"></div>
    <table><tr><td>Number of Items</td><td class="num">{{ $q($f['items']) }}</td></tr></table>
    <div class="rule"></div>
    @foreach($f['taxes'] as $t)
        <table>
            <tr><td>Net Amount</td><td class="num">{{ $n($t['net']) }}</td></tr>
            <tr><td>VAT ({{ $t['rate'] }})</td><td class="num">{{ $n($t['vat']) }}</td></tr>
            <tr><td>Gross Amount</td><td class="num">{{ $n($t['gross']) }}</td></tr>
        </table>
        <div class="rule"></div>
    @endforeach
    <div class="center">
        @if($f['note']){{ $f['note'] }}<br>@endif
        <img src="{{ $f['qr'] }}" alt="QR code" style="width:112px; height:112px; margin-top:4px;"><br>
        Verification code:<br><span class="b" style="font-size:11px;">{{ $f['code'] }}</span><br>
        You can verify this receipt manually at<br>{{ $f['check_at'] }}
        @if($footerText)<br><br>{{ $footerText }}@endif
    </div>
</div>
@endfor
</body>
</html>
