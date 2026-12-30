<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Service report</title>
<style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#0f172a}h1{font-size:18px;margin:0}h2{font-size:13px;margin:18px 0 6px}table{width:100%;border-collapse:collapse}td{padding:5px 0;border-bottom:1px solid #cbd5e1}td+td{text-align:right}.big{font-size:22px;font-weight:bold}</style></head>
<body>
<h1>Service report {{ $r['month'] }}</h1>
<p>{{ $r['shop'] }} · {{ $r['from'] }} to {{ $r['to'] }} · from {{ $us }}</p>
<p class="big">{{ $r['percent'] === null ? 'Nothing measured' : number_format($r['percent'], 2).'% available' }}</p>
<p>Agreed: {{ number_format($r['agreed'], 2) }}%. {{ $r['kept'] ? 'We kept to it.' : 'We did NOT keep to it.' }}</p>
<h2>Minutes</h2>
<table>
<tr><td>In this time</td><td>{{ number_format($r['minutes'], 0, '.', ' ') }}</td></tr>
<tr><td>It did not answer</td><td>{{ $r['down'] }}</td></tr>
<tr><td>Nobody measured (counted as if it did not answer)</td><td>{{ $r['unseen'] }}</td></tr>
<tr><td>Shut for an update, a backup put back or a move (not counted)</td><td>{{ $r['planned'] }}</td></tr>
@if($r['ms'] !== null)<tr><td>Usual time for an answer</td><td>{{ $r['ms'] }} ms</td></tr>@endif
</table>
<h2>Questions to us</h2>
<table>
<tr><td>Asked</td><td>{{ $r['asked'] }}</td></tr>
@if($r['answer_hours'])<tr><td>Not answered within {{ $r['answer_hours'] }} hours</td><td>{{ $r['late'] }}</td></tr>@endif
</table>
<h2>Backups and updates</h2>
<table>
<tr><td>Last backup</td><td>{{ $r['backup'] ?? 'None' }}</td></tr>
<tr><td>A backup was last put back to prove it</td><td>{{ $r['proved'] ?? 'Not yet' }}</td></tr>
@foreach($r['updates'] as $u)<tr><td>Update</td><td>{{ $u }}</td></tr>@endforeach
</table>
@if($r['faults'])<h2>When it did not answer</h2><p>@foreach($r['faults'] as $f){{ $f }}<br>@endforeach</p>@endif
</body></html>
