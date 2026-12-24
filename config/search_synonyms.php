<?php

/*
|--------------------------------------------------------------------------
| Part search: words that mean the same thing
|--------------------------------------------------------------------------
| Supplier lists misspell words and shorten car names ("BREAK PADS", "TOY").
| Any word in a group finds parts described with any other word in it.
| Words of three letters or fewer only match as a whole word, so "CHE" never
| matches "CHECK VALVE". Used by Part::scopeSearch on every part search.
*/

return [
    ['brake', 'break'],
    ['toyota', 'toy'],
    ['volkswagen', 'vw', 'vwkombi'],
    ['mercedes', 'mercedis', 'merc', 'benz'],
    ['chevrolet', 'chev', 'che'],
    ['chrysler', 'chr'],
    ['porsche', 'por'],
    ['mitsubishi', 'mitsubish', 'mitsushi'],
    ['landrover', 'land', 'rover', 'cruiser', 'lan'],
    ['defender', 'difender'],
    ['renault', 'renauld'],
    ['sprinter', 'spinter'],
    ['sentra', 'serntra'],
    ['courier', 'couries'],
    ['ballade', 'ballede', 'ballate'],
    ['kadett', 'kadet'],
    ['sapphire', 'saphire'],
    ['tyre', 'tire'],
    ['shock', 'shocks', 'absorber'],
    ['gearbox', 'transmission'],
    ['bonnet', 'hood'],
    ['windscreen', 'windshield'],
];
