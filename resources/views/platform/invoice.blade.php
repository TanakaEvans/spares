<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 20px; margin: 0 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        .lines { margin-top: 20px; } .lines th { text-align: left; border-bottom: 2px solid #1e293b; padding: 6px 4px; } .lines td { border-bottom: 1px solid #cbd5e1; padding: 6px 4px; }
        .num { text-align: right; } .muted { color: #475569; }
    </style>
</head>
@php($money = fn ($n) => app(\App\Platform\Services\PlatformRules::class)->money((float) $n, 2, $invoice->seller['currency'] ?? null))
@php($credit = $invoice->kind === 'credit')
<body>
<table><tr>
    <td style="width:55%; vertical-align:top;">
        <strong style="font-size:15px;">{{ $invoice->seller['company_name'] }}</strong><br>
        <span class="muted">{!! nl2br(e($invoice->seller['company_address'])) !!}<br>{{ $invoice->seller['company_phone'] }} {{ $invoice->seller['company_email'] }}
        @if($invoice->seller['vat_number'])<br>VAT No: {{ $invoice->seller['vat_number'] }}@endif</span>
    </td>
    <td class="num" style="vertical-align:top;">
        <h1>{{ $credit ? 'CREDIT NOTE' : ($invoice->vat_rate > 0 ? 'TAX INVOICE' : 'INVOICE') }}</h1>
        {{ $invoice->number }}<br>Date {{ $invoice->issued_on->format('d M Y') }}<br>
        @unless($credit)Due {{ $invoice->due_on->format('d M Y') }}@else For {{ \App\Platform\Models\PlatformInvoice::whereKey($invoice->credits_id)->value('number') }}@endunless
    </td>
</tr></table>
<p style="margin-top:20px;"><span class="muted">For</span><br><strong>{{ $invoice->buyer['name'] }}</strong><br>{{ $invoice->buyer['contact'] }}<br>{{ $invoice->buyer['email'] }}</p>
@if($invoice->period_from)<p class="muted">Period {{ $invoice->period_from->format('d M Y') }} to {{ $invoice->period_to?->format('d M Y') }}</p>@endif
<table class="lines">
    <tr><th>What</th><th class="num">Amount</th></tr>
    @foreach($invoice->lines as $line)<tr><td>{{ $line['label'] }}</td><td class="num">{{ $money($line['amount']) }}</td></tr>@endforeach
    @if($invoice->vat_rate > 0)
        <tr><td class="num">Before VAT</td><td class="num">{{ $money($invoice->subtotal) }}</td></tr>
        <tr><td class="num">VAT {{ $invoice->vat_rate + 0 }}%</td><td class="num">{{ $money($invoice->vat) }}</td></tr>
    @endif
    <tr><td class="num"><strong>Total</strong></td><td class="num"><strong>{{ $money($invoice->total) }}</strong></td></tr>
    @if($invoice->paid > 0)<tr><td class="num">Paid</td><td class="num">{{ $money($invoice->paid) }}</td></tr>
    <tr><td class="num"><strong>Still to pay</strong></td><td class="num"><strong>{{ $money($invoice->owing()) }}</strong></td></tr>@endif
</table>
@if(! $credit && $invoice->seller['bank_account'])
<p style="margin-top:24px;">Pay by transfer to {{ $invoice->seller['bank_account_name'] }}, {{ $invoice->seller['bank_name'] }}, account {{ $invoice->seller['bank_account'] }}, branch {{ $invoice->seller['bank_branch'] }}.<br>
Your reference: <strong>{{ $invoice->buyer['reference'] }}</strong></p>
@endif
@if($credit && $invoice->reason)<p class="muted">Reason: {{ $invoice->reason }}</p>@endif
</body>
</html>
