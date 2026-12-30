<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $requisition->number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1A2744; padding: 24px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lines th { text-align: left; font-size: 9px; color: #555; border-bottom: 1px solid #0F1B35; padding: 6px 8px; }
        table.lines td { padding: 6px 8px; border-bottom: 1px solid #ddd; }
        .num { text-align: right; }
        .block { margin-bottom: 12px; font-size: 10px; color: #333; }
        .sign td { width: 50%; padding: 40px 24px 0 0; font-size: 10px; }
        .sign span { display: block; border-top: 1px solid #0F1B35; padding-top: 4px; }
    </style>
</head>
<body>
    @php($words = ['waiting_approval' => 'Waiting for approval', 'not_approved' => 'Not approved', 'part_ordered' => 'Partly ordered', 'draft' => 'Not sent yet'])
    @include('print.partials.document-header', [
        'identity' => $identity,
        'documentTitle' => 'PURCHASE REQUISITION',
        'meta' => array_filter([
            'Number' => $requisition->number,
            'Date' => $requisition->created_at->format('d M Y'),
            'Needed by' => $requisition->needed_by?->format('d M Y'),
            'Status' => $words[$requisition->state()] ?? ucfirst($requisition->state()),
        ]),
    ])

    <div class="block">
        <strong>Asked by:</strong> {{ $requisition->requestedBy?->name }} · {{ $requisition->branch?->name }}
        @if($requisition->urgent) · <strong>URGENT</strong>@endif
        @if($requisition->purpose)<br><strong>For:</strong> {{ $requisition->purpose }}@endif
    </div>

    <table class="lines">
        <thead><tr><th>Part number</th><th>Description</th><th class="num">Asked</th><th class="num">Ordered</th><th class="num">Received</th></tr></thead>
        <tbody>
            @foreach($requisition->lines as $line)
                <tr>
                    <td>{{ $line->part?->part_number }}</td>
                    <td>{{ $line->part?->description }}</td>
                    <td class="num">{{ (float) $line->qty }}</td>
                    <td class="num">{{ $line->ordered_qty }}</td>
                    <td class="num">{{ $line->received_qty }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="sign" style="width:100%"><tr>
        <td><span>Asked by: {{ $requisition->requestedBy?->name }}</span></td>
        <td><span>Approved by: {{ $requisition->state() === 'not_approved' ? '' : $requisition->decidedBy?->name }}</span></td>
    </tr></table>

    @include('print.partials.document-footer', ['identity' => $identity, 'footerText' => 'For use inside the business. This is not an order.'])
</body>
</html>
