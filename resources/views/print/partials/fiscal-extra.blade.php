{{-- What our own document knows beside the fiscal receipt: change, deposit for an old unit, the other currency. $doc: SalesDocument --}}
@php($deposit = (float) $doc->deposits_total)
@php($change = $doc->payments->map->change()->filter())
@if($deposit > 0 || $change->isNotEmpty() || $doc->currency)
    <table style="margin-top:4px;">
        @if($doc->currency)<tr><td>Rate used: 1 = {{ rtrim(rtrim((string) $doc->exchange_rate, '0'), '.') }} {{ $doc->currency }}</td><td class="num"></td></tr>@endif
        @if($deposit > 0)<tr><td>Deposit for old unit, held apart (not a sale)</td><td class="num">{{ number_format($deposit, 2) }}</td></tr>@endif
        @foreach($change as $c)<tr><td>Change</td><td class="num">{{ $c['symbol'] }}{{ number_format($c['amount'], 2) }}</td></tr>@endforeach
    </table>
@endif
