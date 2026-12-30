<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->document_number }}</title>
    <style>@include('print.partials.slip-style')</style>
</head>
<body>
    @for($copy = 1; $copy <= ($copies ?? 1); $copy++)
    <div class="slip" @if($copy > 1) style="page-break-before: always" @endif>
    @include('print.partials.document-header-thermal', ['identity' => $identity])

    <table>
        <tr><td>{{ $invoice->document_number }}</td><td class="num">{{ $invoice->document_date->format('d/m/Y') }}</td></tr>
        <tr><td colspan="2">Customer: {{ $invoice->customer?->name ?? 'Cash' }}</td></tr>
        <tr><td colspan="2">Cashier: {{ $invoice->salesperson?->name ?? '—' }}</td></tr>
    </table>
    <div class="rule"></div>

    <table>
            @foreach($invoice->lines as $line)
                @include('print.partials.kit-heading', ['line' => $line, 'before' => $loop->first ? null : $invoice->lines[$loop->index - 1], 'cols' => 2])
            <tr>
                <td colspan="2">{{ $line->part?->part_number ?? '' }} {{ $line->description }}</td>
            </tr>
            <tr>
                <td>{{ number_format((float) $line->qty, 2) }} x {{ number_format((float) $line->unit_price, 2) }}@if((float) $line->discount_pct > 0) <span style="white-space:nowrap">-{{ number_format((float) $line->discount_pct, 0) }}%</span>@endif</td>
                <td class="num">{{ number_format((float) $line->line_total_incl, 2) }}</td>
            </tr>
        @endforeach
    </table>
    <div class="rule"></div>

    <table>
        <tr><td>Subtotal</td><td class="num">{{ number_format((float) $invoice->subtotal_excl, 2) }}</td></tr>
        @if((float) $invoice->lines->max('vat_rate') > 0)<tr><td>VAT</td><td class="num">{{ number_format((float) $invoice->vat_amount, 2) }}</td></tr>@endif
        @if((float) $invoice->deposits_total > 0)<tr><td>Deposit, old unit</td><td class="num">{{ number_format((float) $invoice->deposits_total, 2) }}</td></tr>@endif
        <tr class="tot"><td>TOTAL</td><td class="num">{{ number_format((float) $invoice->total_incl, 2) }}</td></tr>
        @if($second = app(\App\Services\PayWayService::class)->second((float) $invoice->total_incl, $invoice->branch_id, $invoice->document_date))<tr><td colspan="2" class="num">= {{ $second }}</td></tr>@endif
    </table>
    <div class="rule"></div>

    <table>
        @foreach($invoice->payments as $p)
            <tr><td>{{ $p->says() }}@if($p->amount_fc) ({{ $p->symbol() }}{{ number_format((float) $p->amount_fc, 2) }} at {{ rtrim(rtrim((string) $p->exchange_rate, '0'), '.') }})@endif</td><td class="num">{{ number_format((float) $p->amount, 2) }}</td></tr>
            @if((float) $p->tendered > 0)
                <tr><td>Tendered</td><td class="num">{{ $p->symbol() }}{{ number_format((float) $p->tendered, 2) }}</td></tr>
            @endif
        @endforeach
        @foreach($invoice->payments->map->change()->filter() as $change)
            <tr><td>CHANGE</td><td class="num">{{ $change['symbol'] }}{{ number_format($change['amount'], 2) }}</td></tr>
        @endforeach
    </table>
    <div class="rule"></div>

    @include('print.partials.document-stamp-thermal', [
        'stamp' => app(\App\Services\DocumentStampService::class)->forSalesDocument($invoice),
    ])
    <div class="rule"></div>

    <div class="center">
        @if((float) $invoice->deposits_total > 0)Bring the old unit and this slip<br>to get the deposit back.<br>@endif
        @if($identity['vat_number'])VAT No: {{ $identity['vat_number'] }}<br>@endif
        {{ $footerText }}<br>
        Thank you!
    </div>
    </div>
    @endfor
</body>
</html>
