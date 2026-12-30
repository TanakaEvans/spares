{{-- ZIMRA specification 7.2, chapter 10.2: A4, prices with VAT. Also the return. $f from FiscalPaper::receipt(). --}}
@php($n = fn ($v) => number_format((float) $v, 2))
@php($q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $f['reference'] }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; padding: 24px; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .title { text-align: center; font-weight: bold; font-size: 17px; margin: 12px 0; }
        .half { width: 50%; padding: 8px 12px 8px 0; line-height: 1.5; }
        .head { font-weight: bold; border-bottom: 1px solid #111; margin-bottom: 4px; }
        table.info { border-top: 1px solid #111; border-bottom: 1px solid #111; margin-top: 8px; }
        table.info td { padding: 3px 0; }
        table.lines { margin-top: 12px; }
        table.lines th { text-align: left; border-bottom: 1px solid #111; padding: 5px 6px; }
        table.lines th.num { text-align: right; }
        table.lines td { padding: 5px 6px; border-bottom: 1px solid #ccc; }
        .totals { width: 320px; margin: 10px 0 0 auto; }
        .totals td { padding: 3px 6px; }
        .grand td { font-weight: bold; font-size: 13px; border-top: 2px solid #111; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width:45%;">@if($logo = \App\Support\BrandFiles::path($identity['logo'] ?? null))<img src="{{ $logo }}" alt="" style="max-height:80px; max-width:220px;">@endif</td>
            <td style="text-align:right; line-height:1.5;">Verification code<br><strong style="font-size:12px;">{{ $f['code'] }}</strong><br>You can verify this receipt manually at<br>{{ $f['check_at'] }}</td>
            <td style="width:112px; text-align:right;"><img src="{{ $f['qr'] }}" alt="QR code" style="width:104px; height:104px;"></td>
        </tr>
    </table>
    <div class="title">{{ $f['title'] }}</div>
    @if($f['test'])<div class="title" style="font-size:13px;">{{ $f['test'] }}</div>@endif
    <table>
        <tr>
            <td class="half">
                <div class="head">SELLER</div>
                <strong>{{ $f['seller']['name'] }}</strong><br>{{ $f['seller']['tin_label'] }}: {{ $f['seller']['tin'] }}
                @if($f['seller']['vat'])<br>VAT No: {{ $f['seller']['vat'] }}@endif
                @if($f['seller']['branch'])<br>{{ $f['seller']['branch'] }}@endif
                <br>{{ $f['seller']['address'] }}
                @if($f['seller']['email'])<br>{{ $f['seller']['email'] }}@endif
                @if($f['seller']['phone'])<br>{{ $f['seller']['phone'] }}@endif
            </td>
            <td class="half">
                @if($f['buyer'])
                    <div class="head">BUYER</div>
                    <strong>{{ $f['buyer']['name'] }}</strong><br>{{ $f['seller']['tin_label'] }}: {{ $f['buyer']['tin'] }}
                    @if($f['buyer']['vat'])<br>VAT: {{ $f['buyer']['vat'] }}@endif
                @elseif($doc->customer && ! $doc->customer->is_walk_in)
                    <div class="head">CUSTOMER</div>
                    <strong>{{ $doc->customer->name }}</strong>
                @endif
            </td>
        </tr>
    </table>
    <table class="info">
        <tr><td>Invoice No: <strong>{{ $f['number'] }}</strong></td><td>Fiscal day No: {{ $f['day'] }}</td></tr>
        <tr><td>Customer reference No: <strong>{{ $f['reference'] }}</strong></td><td>Date: {{ $f['at'] }}</td></tr>
        <tr><td>Device Serial No: {{ $f['serial'] }}</td><td>Fiscal device ID: {{ $f['device'] }}</td></tr>
        @if($f['original'])
            <tr><td colspan="2" style="padding-top:8px;"><strong>CREDITED INVOICE</strong></td></tr>
            <tr><td>Invoice No: {{ $f['original']['number'] }}</td><td>Date: {{ $f['original']['at'] }}</td></tr>
            <tr><td>Customer reference No: {{ $f['original']['reference'] }}</td><td>Device Serial No: {{ $f['original']['serial'] }}</td></tr>
        @endif
    </table>
    <table class="lines">
        <thead><tr><th>Code</th><th>Description</th><th class="num">Qty</th><th class="num">Price</th><th class="num">VAT</th><th class="num">Total amount (incl. tax)</th></tr></thead>
        <tbody>
            @foreach($f['lines'] as $l)
                <tr><td>{{ $l['code'] }}</td><td>{{ $l['name'] }}</td><td class="num">{{ $q($l['qty']) }}</td><td class="num">{{ $n($l['price']) }}</td><td class="num">{{ $l['vat'] === null ? '-' : $n($l['vat']) }}</td><td class="num">{{ $n($l['total']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        @foreach($f['taxes'] as $t)<tr><td>{{ $t['rate'] === 'Exempt' ? 'Exempt from VAT, on' : 'Total '.$t['rate'].' VAT, on' }} {{ $n($t['gross']) }}</td><td class="num">{{ $n($t['vat']) }}</td></tr>@endforeach
        <tr class="grand"><td>Invoice total, {{ $f['currency'] }}</td><td class="num">{{ $n($f['total']) }}</td></tr>
        @foreach($f['payments'] as $p)<tr><td>{{ $p['name'] }}</td><td class="num">{{ $n($p['amount']) }}</td></tr>@endforeach
    </table>
    <div class="totals" style="margin-top:0;">@include('print.partials.fiscal-extra')</div>
    @if($f['note'])<p style="margin-top:14px;">{{ $f['note'] }}</p>@endif
    @if($doc->order_number)<p style="margin-top:6px;">Your order: {{ $doc->order_number }}</p>@endif
    @if($doc->notes)<p style="margin-top:6px;">{{ $doc->notes }}</p>@endif
    @include('print.partials.document-footer', ['identity' => $identity, 'footerText' => $footerText])
</body>
</html>
