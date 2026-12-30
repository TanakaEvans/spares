<?php

/*
| What *Build it for me* looks for (docs/product/05-service-kits.md §5.2).
| category = code in database/data/part_categories.csv. Quantities are a start;
| the user checks every line before saving.
*/

$part = fn (string $label, string $category, float $qty = 1) => ['type' => 'part', 'label' => $label, 'category' => $category, 'qty' => $qty];
$labour = fn (string $label, string $words, float $hours) => ['type' => 'labour', 'label' => $label, 'words' => $words, 'qty' => $hours];
$oil = ['type' => 'choose', 'label' => 'Engine oil', 'category' => 'OIL-ENG', 'qty' => 5];

return ['templates' => [
    'minor_service' => ['label' => 'Minor service', 'kind' => 'service', 'km' => 10000, 'months' => 12,
        'lines' => [$part('Oil filter', 'ENG-FLT-OIL'), $part('Air filter', 'ENG-FLT-AIR'), $oil, $labour('Minor service', 'minor service', 1.5)]],
    'major_service' => ['label' => 'Major service', 'kind' => 'service', 'km' => 30000, 'months' => 24,
        'lines' => [$part('Oil filter', 'ENG-FLT-OIL'), $part('Air filter', 'ENG-FLT-AIR'), $part('Fuel filter', 'ENG-FLT-FUE'), $part('Cabin filter', 'ENG-FLT-CAB'), $part('Plugs', 'ELE-PLG', 4), $oil, $labour('Major service', 'major service', 3)]],
    'front_brakes' => ['label' => 'Brake pads and discs', 'kind' => 'repair', 'km' => null, 'months' => null,
        'lines' => [$part('Brake pads', 'BRK-PAD'), $part('Brake discs', 'BRK-DSC', 2), $labour('Brakes', 'brake', 1.5)]],
    'clutch' => ['label' => 'Clutch', 'kind' => 'repair', 'km' => null, 'months' => null,
        'lines' => [$part('Clutch kit', 'TRN-CLU'), $labour('Clutch', 'clutch', 4)]],
    'timing_belt' => ['label' => 'Timing belt', 'kind' => 'repair', 'km' => 90000, 'months' => 60,
        'lines' => [$part('Timing belt kit', 'BLT-TIM'), $part('Tensioner', 'BLT-TEN'), $part('Water pump', 'ENG-CLG-WPP'), $labour('Timing belt', 'timing belt', 3)]],
]];
