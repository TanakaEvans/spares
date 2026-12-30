<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Delivery {{ $run->id }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1A2744; padding: 24px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { text-align: left; font-size: 10px; color: #555; border-bottom: 1px solid #0F1B35; padding: 5px 6px; }
        td { padding: 6px; border-bottom: 1px solid #ddd; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .box { display: inline-block; width: 11px; height: 11px; border: 1px solid #333; }
        .next { page-break-before: always; }
        .sign td { border: 0; padding-top: 34px; width: 50%; }
        .line { border-top: 1px solid #333; padding-top: 4px; font-size: 10px; color: #555; }
    </style>
</head>
<body>
    @php $many = fn ($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'); @endphp
    @include('print.partials.document-header', ['identity' => $identity, 'documentTitle' => 'PICK LIST', 'meta' => array_filter(['Delivery' => $run->id, 'Date' => $run->created_at->format('d M Y H:i'), 'Driver' => $run->driver])])
    <table><thead><tr><th>Shelf</th><th>Part</th><th class="num">Take</th><th>For</th><th></th></tr></thead><tbody>
        @foreach($pick as $p)<tr><td>{{ $p['shelf'] ?: '—' }}</td><td><strong>{{ $p['part']->part_number }}</strong><br>{{ $p['part']->description }}</td><td class="num"><strong>{{ $many($p['qty']) }}</strong></td><td>{{ $p['for'] }}</td><td><span class="box"></span></td></tr>@endforeach
    </tbody></table>
    @foreach($moves as $m)
        <div class="next"></div>
        @include('print.partials.document-header', ['identity' => $identity, 'documentTitle' => 'DELIVERY', 'meta' => array_filter(['To' => $m->toBranch->name, 'Stock move' => $m->transfer_number, 'Delivery' => $run->id, 'Driver' => $run->driver])])
        <table><thead><tr><th>Part</th><th></th><th class="num">Quantity</th><th></th></tr></thead><tbody>
            @foreach($m->lines->sortBy('part.part_number') as $l)<tr><td><strong>{{ $l->part->part_number }}</strong></td><td>{{ $l->part->description }}</td><td class="num">{{ $many((float) $l->qty) }}</td><td class="num"><span class="box"></span></td></tr>@endforeach
        </tbody></table>
        <table class="sign"><tr><td><div class="line">Received by</div></td><td><div class="line">Date and time</div></td></tr></table>
    @endforeach
</body>
</html>
