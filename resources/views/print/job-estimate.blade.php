<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $estimate->number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1A2744; padding: 24px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lines th { text-align: left; font-size: 10px; color: #555; border-bottom: 1px solid #0F1B35; padding: 6px 8px; }
        table.lines td { padding: 6px 8px; border-bottom: 1px solid #eee; }
        .num, table.lines th.num { text-align: right; }
        .totals { width: 260px; margin-left: auto; margin-top: 10px; }
        .totals td { padding: 3px 8px; }
        .totals .grand { font-size: 13px; font-weight: bold; border-top: 2px solid #0F1B35; }
        .block { margin-bottom: 8px; color: #333; }
        .sign { width: 100%; margin-top: 34px; }
        .sign td { width: 50%; padding-right: 24px; }
        .line { border-top: 1px solid #333; padding-top: 4px; font-size: 10px; color: #555; }
    </style>
</head>
<body>
    @php($taxed = $sum['vat'] > 0)
    @include('print.partials.document-header', [
        'identity' => $identity,
        'documentTitle' => $estimate->kind === 'extra' ? 'ESTIMATE FOR EXTRA WORK' : 'ESTIMATE',
        'meta' => ['Estimate' => $estimate->number, 'Date' => ($estimate->sent_at ?? now())->format('d M Y'), 'Job' => $job->job_number],
    ])

    <p class="block"><strong>For:</strong> {{ $job->customer?->name ?? '—' }}@if($job->customer?->phone) · {{ $job->customer->phone }}@endif</p>
    <p class="block"><strong>Car:</strong> {{ $job->vehicle?->label() ?? '—' }}@if($job->odometer_in) · {{ number_format($job->odometer_in, 0, '.', ' ') }} km @endif</p>
    @if($job->reported_fault)<p class="block"><strong>You told us:</strong> {{ $job->reported_fault }}</p>@endif

    <table class="lines">
        <thead><tr><th>Work and parts</th><th class="num">Qty</th><th class="num">Price{{ $taxed ? ' with VAT' : '' }}</th></tr></thead>
        <tbody>
            @foreach($sum['lines'] as $line)
                <tr>
                    <td>{{ $line['model']->description }}@if($line['model']->kit_name) <span style="color:#555">({{ $line['model']->kit_name }})</span>@endif</td>
                    <td class="num">{{ $line['type'] === 'labour' ? ($line['model']->exists ? (float) $line['model']->hours.' h' : '') : (float) $line['model']->qty }}</td>
                    <td class="num">{{ number_format($line['maths']['line_total_incl'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        @if($taxed)
            <tr><td>Before VAT</td><td class="num">{{ number_format($sum['parts'] + $sum['labour'], 2) }}</td></tr>
            <tr><td>VAT</td><td class="num">{{ number_format($sum['vat'], 2) }}</td></tr>
        @endif
        <tr class="grand"><td>TOTAL</td><td class="num">{{ number_format($sum['total'], 2) }}</td></tr>
    </table>

    <table class="sign"><tr>
        <td><div class="line">I agree to this work: name and signature</div></td>
        <td><div class="line">Date</div></td>
    </tr></table>

    @include('print.partials.document-stamp', ['stamp' => app(\App\Services\DocumentStampService::class)->build('estimate', $estimate->number, [
        'Date' => ($estimate->sent_at ?? now())->format('d M Y'), 'Total' => number_format($sum['total'], 2), 'Party' => $job->customer?->name ?? '—',
    ])])
    @include('print.partials.document-footer', ['identity' => $identity, 'footerText' => $footerText])
</body>
</html>
