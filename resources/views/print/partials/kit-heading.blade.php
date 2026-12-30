{{-- The name of a kit above its first part, and where loose parts begin again. $line, $before (the line above it, or null), $cols --}}
@if($line->kit_ref !== $before?->kit_ref && ($line->kit_ref || $before) && app(\App\Services\SettingsService::class)->get('sales.kit_print_style') === 'heading')
    <tr><td colspan="{{ $cols }}"><strong>{{ $line->kit_ref ? $line->kit_name : 'Other parts' }}</strong></td></tr>
@endif
