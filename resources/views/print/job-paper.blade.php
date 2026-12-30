<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $job->job_number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1A2744; padding: 24px; }
        h2 { font-size: 12px; margin: 14px 0 4px; }
        table.lines { width: 100%; border-collapse: collapse; }
        table.lines th { text-align: left; font-size: 10px; color: #555; border-bottom: 1px solid #0F1B35; padding: 5px 8px; }
        table.lines td { padding: 5px 8px; border-bottom: 1px solid #ddd; }
        .num, table.lines th.num { text-align: right; }
        .block { margin-bottom: 6px; color: #333; }
        .two { width: 100%; } .two td { vertical-align: top; }
        .sign { width: 100%; margin-top: 34px; } .sign td { width: 50%; padding-right: 24px; vertical-align: bottom; }
        .line { border-top: 1px solid #333; padding-top: 4px; font-size: 10px; color: #555; }
        .box { display: inline-block; width: 11px; height: 11px; border: 1px solid #333; }
    </style>
</head>
<body>
    @php
        $date = match ($what) { 'checkin' => $check->in_at, 'release' => $check?->collected_at ?? now(), default => $job->cameOn() };
        $number = fn ($n) => number_format($n, 0, '.', ' ').' km';
    @endphp
    @include('print.partials.document-header', [
        'identity' => $identity,
        'documentTitle' => ['card' => 'JOB CARD', 'checkin' => 'CHECK-IN SHEET', 'release' => 'RELEASE NOTE'][$what],
        'meta' => array_filter(['Job' => $job->job_number, 'Date' => $date->format('d M Y H:i'), 'Invoice' => $what === 'release' ? $job->invoice?->document_number : null]),
    ])
    <p class="block"><strong>Customer:</strong> {{ $job->customer?->name ?? '—' }}@if($job->customer?->phone) · {{ $job->customer->phone }}@endif</p>
    <p class="block"><strong>Car:</strong> {{ $job->vehicle?->label() ?? '—' }}@if($job->vehicle?->colour) · {{ $job->vehicle->colour }}@endif @if($job->vehicle?->vin) · VIN {{ $job->vehicle->vin }}@endif</p>
    <p class="block"><strong>Kilometres:</strong> {{ $job->odometer_in ? $number($job->odometer_in).' when it came' : '—' }}@if($what === 'release' && $job->odometer_out), {{ $number($job->odometer_out) }} when it left @endif</p>

    @if($what === 'card')
        <p class="block"><strong>Mechanic:</strong> {{ $job->technician?->name ?? '________________' }} @if($job->promised_at) &nbsp; <strong>Ready by:</strong> {{ $job->promised_at->format('d M Y H:i') }}@endif</p>
        @if($job->reported_fault)<h2>What the customer told us</h2><p class="block">{{ $job->reported_fault }}</p>@endif
        <h2>Work to do</h2>
        <table class="lines"><thead><tr><th>Work</th><th class="num">Hours</th><th style="width:50px">Done</th></tr></thead><tbody>
            @forelse($job->labours as $l)<tr><td>{{ $l->description }}</td><td class="num">{{ (float) $l->hours }}</td><td><span class="box"></span></td></tr>@empty<tr><td colspan="3">&nbsp;</td></tr>@endforelse
        </tbody></table>
        <h2>Parts</h2>
        <table class="lines"><thead><tr><th>Part</th><th>Number</th><th class="num">Qty</th><th style="width:50px">Fitted</th></tr></thead><tbody>
            @forelse($job->parts->whereNotIn('status', ['returned', 'not_needed']) as $p)<tr><td>{{ $p->description }}</td><td>{{ $p->part?->part_number }}</td><td class="num">{{ (float) $p->qty }}</td><td><span class="box"></span></td></tr>@empty<tr><td colspan="4">&nbsp;</td></tr>@endforelse
        </tbody></table>
        @if($finalItems)<h2>Before the car leaves</h2><table class="lines"><tbody>@foreach($finalItems as $i)<tr><td>{{ $i }}</td><td style="width:50px"><span class="box"></span></td></tr>@endforeach</tbody></table>@endif
    @endif

    @if($what === 'checkin')
        <table class="two"><tr><td>
            <h2>In the car</h2>
            <table class="lines"><tbody>@foreach($check->in_answers ?? [] as $a)<tr><td>{{ $a['item'] }}</td><td style="width:60px"><strong>{{ $a['answer'] === 'yes' ? 'Yes' : 'No' }}</strong></td></tr>@endforeach
                @if($check->fuel !== null)<tr><td>Fuel</td><td><strong>{{ \App\Models\JobCardCheck::FUEL[$check->fuel] }}</strong></td></tr>@endif</tbody></table>
            @if($check->remarks)<h2>Other things we saw</h2><p class="block">{{ $check->remarks }}</p>@endif
        </td><td style="width:190px; padding-left:20px">
            <h2>Marks on the car</h2>
            <img src="{{ \App\Support\CarOutline::picture($check->marks ?? []) }}" style="width:120px; height:240px" alt="">
            @forelse($check->marks ?? [] as $i => $m)<p>{{ $i + 1 }}. {{ \App\Models\JobCardCheck::MARKS[$m['kind']] ?? $m['kind'] }}</p>@empty<p>No marks.</p>@endforelse
        </td></tr></table>
        <table class="sign"><tr>
            <td>@if($signature)<img src="{{ $signature }}" style="height:50px" alt="">@endif<div class="line">{{ $check->signed_by ? "Signed by {$check->signed_by}" : 'I agree that this is right: name and signature' }}</div></td>
            <td><div class="line">Date: {{ $check->in_at->format('d M Y H:i') }}</div></td>
        </tr></table>
    @endif

    @if($what === 'release')
        @if($job->work_done || $job->labours->isNotEmpty())<h2>Work done</h2>@if($job->work_done)<p class="block">{{ $job->work_done }}</p>@endif
            @foreach($job->labours as $l)<p>• {{ $l->description }}</p>@endforeach @endif
        @if($check?->out_answers)<h2>Checked before leaving @if($check->outBy)by {{ $check->outBy->name }}@endif</h2>
            <table class="lines"><tbody>@foreach($check->out_answers as $a)<tr><td>{{ $a['item'] }}</td><td style="width:120px"><strong>{{ $a['answer'] === 'ok' ? 'In order' : 'Not on this car' }}</strong></td></tr>@endforeach</tbody></table>@endif
        @if($check?->returned)<h2>Given back with the car</h2><p class="block">{{ $check->returned }}</p>@endif
        <table class="sign"><tr>
            <td><div class="line">{{ $check?->collected_by ? "Collected by {$check->collected_by}" : 'Collected by: name' }}, signature</div></td>
            <td><div class="line">Date</div></td>
        </tr></table>
    @endif

    @if($what !== 'card')
        @include('print.partials.document-stamp', ['stamp' => app(\App\Services\DocumentStampService::class)->build($what === 'checkin' ? 'check-in sheet' : 'release note', $job->job_number, [
            'Date' => $date->format('d M Y'), 'Car' => $job->vehicle?->registration ?? '—', 'Party' => $job->customer?->name ?? '—',
        ])])
    @endif
    @include('print.partials.document-footer', ['identity' => $identity, 'footerText' => $footerText])
</body>
</html>
