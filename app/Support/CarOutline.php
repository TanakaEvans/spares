<?php

namespace App\Support;

/** The car seen from above with its marks, for paper. The screen draws the same file. */
class CarOutline
{
    /** @param list<array{x:float,y:float,kind:string}> $marks */
    public static function picture(array $marks): string
    {
        $o = json_decode((string) file_get_contents(resource_path('data/car-outline.json')), true);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$o['width'].' '.$o['height'].'">';
        foreach ($o['shapes'] as $d) {
            $svg .= '<path d="'.$d.'" fill="none" stroke="#444444" stroke-width="2"/>';
        }
        foreach (array_values($marks) as $i => $m) {
            $x = round((float) $m['x'] / 100 * $o['width'], 1);
            $y = round((float) $m['y'] / 100 * $o['height'], 1);
            $svg .= "<circle cx=\"{$x}\" cy=\"{$y}\" r=\"10\" fill=\"#B91C1C\"/><text x=\"{$x}\" y=\"".($y + 4).'" font-size="12" font-family="DejaVu Sans" text-anchor="middle" fill="#ffffff">'.($i + 1).'</text>';
        }

        return 'data:image/svg+xml;base64,'.base64_encode($svg.'</svg>');
    }
}
