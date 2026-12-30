<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->document_number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1A2744; padding: 24px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lines th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: 0.5px;
                         color: #888; border-bottom: 1px solid #0F1B35; padding: 6px 8px; }
        table.lines td { padding: 6px 8px; border-bottom: 1px solid #eee; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .totals { width: 260px; margin-left: auto; margin-top: 10px; }
        .totals td { padding: 3px 8px; }
        .totals .grand { font-size: 13px; font-weight: bold; border-top: 2px solid #0F1B35; }
        .block { margin-bottom: 12px; font-size: 10px; color: #444; }
        .block strong { color: #0F1B35; }
        .pay { width: 260px; margin-top: 12px; font-size: 10px; color: #444; }
        .pay td { padding: 2px 8px; }
    </style>
</head>
<body>
    @php($rate = (float) $invoice->lines->max('vat_rate'))
    @php($taxed = $rate > 0)
    @include('print.partials.document-header', [
        'identity' => $identity,
        'documentTitle' => $taxed ? 'TAX INVOICE' : 'INVOICE',
        'meta' => [
            'Invoice No' => $invoice->document_number,
            ...($invoice->order_number ? ['Your order' => $invoice->order_number] : []),
            'Date' => $invoice->document_date->format('d M Y'),
            'Branch' => $invoice->branch?->name,
        ],
    ])

    <div class="block">
        <strong>Bill to:</strong> {{ $invoice->customer?->name ?? 'Cash Customer' }}
        @if($invoice->customer?->vat_number) · VAT {{ $invoice->customer->vat_number }}@endif
        @if($invoice->customer?->phone) · {{ $invoice->customer->phone }}@endif
        @if($invoice->vehicle)<br><strong>Car:</strong> {{ $invoice->vehicle->label() }}@endif
    </div>

    <table class="lines">
        <thead>
            <tr>
                <th>Part No</th>
                <th>Description</th>
                <th class="num">Qty</th>
                <th class="num">Unit{{ $taxed ? ' (excl)' : '' }}</th>
                <th class="num">Disc</th>
                @if($taxed)<th class="num">VAT</th>@endif
                <th class="num">Total{{ $taxed ? ' (incl)' : '' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->lines as $line)
                @include('print.partials.kit-heading', ['line' => $line, 'before' => $loop->first ? null : $invoice->lines[$loop->index - 1], 'cols' => $taxed ? 7 : 6])
                <tr>
                    <td>{{ $line->part?->part_number }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ number_format((float) $line->qty, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->unit_price, 2) }}</td>
                    <td class="num">{{ (float) $line->discount_pct > 0 ? number_format((float) $line->discount_pct, 1).'%' : '—' }}</td>
                    @if($taxed)<td class="num">{{ number_format((float) $line->vat_amount, 2) }}</td>@endif
                    <td class="num">{{ number_format((float) $line->line_total_incl, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal{{ $taxed ? ' (excl VAT)' : '' }}</td><td class="num">{{ number_format((float) $invoice->subtotal_excl, 2) }}</td></tr>
        @if((float) $invoice->discount_amount > 0)
            <tr><td>Discount</td><td class="num">-{{ number_format((float) $invoice->discount_amount, 2) }}</td></tr>
        @endif
        @if($taxed)<tr><td>VAT ({{ rtrim(rtrim(number_format($rate, 2), '0'), '.') }}%)</td><td class="num">{{ number_format((float) $invoice->vat_amount, 2) }}</td></tr>@endif
        @if((float) $invoice->deposits_total > 0)<tr><td>Deposit held for old unit</td><td class="num">{{ number_format((float) $invoice->deposits_total, 2) }}</td></tr>@endif
        <tr class="grand"><td>TOTAL</td><td class="num">{{ number_format((float) $invoice->total_incl, 2) }}</td></tr>
        @if($second = app(\App\Services\PayWayService::class)->second((float) $invoice->total_incl, $invoice->branch_id, $invoice->document_date))<tr><td colspan="2" class="num">= {{ $second }}</td></tr>@endif
    </table>

    <table class="pay" style="margin-left:auto;">
        @foreach($invoice->payments as $p)
            <tr>
                <td>{{ $p->says() }}@if($p->amount_fc) ({{ $p->symbol() }}{{ number_format((float) $p->amount_fc, 2) }} at {{ rtrim(rtrim((string) $p->exchange_rate, '0'), '.') }})@endif @if($p->reference) ({{ $p->reference }})@endif</td>
                <td class="num">{{ number_format((float) $p->amount, 2) }}</td>
            </tr>
        @endforeach
        @foreach($invoice->payments->map->change()->filter() as $change)
            <tr><td>Change</td><td class="num">{{ $change['symbol'] }}{{ number_format($change['amount'], 2) }}</td></tr>
        @endforeach
    </table>

    @if((float) $invoice->deposits_total > 0)
        <div class="block" style="margin-top:10px;">The deposit is given back when the old unit is brought in with this invoice. It carries no VAT.</div>
    @endif

    @include('print.partials.document-stamp', [
        'stamp' => app(\App\Services\DocumentStampService::class)->forSalesDocument($invoice),
    ])

    @include('print.partials.document-footer', [
        'identity' => $identity,
        'footerText' => $footerText,
    ])
</body>
</html>
