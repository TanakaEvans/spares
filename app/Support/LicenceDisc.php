<?php

namespace App\Support;

/**
 * The barcode on a South African licence disc, as a 2D scanner types it: fields
 * between % signs. The VIN is the anchor, because the fields before the number
 * plate are not the same on every disc.
 */
class LicenceDisc
{
    /** @return array{registration:string, description:string, make:string, model:string, colour:string, vin:string, engine_code:string, licence_expiry:?string}|null */
    public static function read(string $code): ?array
    {
        $f = array_map('trim', explode('%', trim($code)));
        if (count($f) < 10) {
            return null;
        }
        // The expiry date ends the disc; the VIN is two fields before it.
        $date = collect($f)->search(fn (string $x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) === 1);
        $vin = $date !== false ? $date - 2 : collect($f)->search(fn (string $x) => preg_match('/^[A-HJ-NPR-Z0-9]{17}$/i', $x) === 1);
        if ($vin === false || $vin < 6 || ! preg_match('/^[A-Z0-9 -]{2,12}$/i', $f[$vin - 6])) {
            return null;
        }
        [$y, $m, $d] = $date !== false ? array_map('intval', explode('-', $f[$date])) : [0, 0, 0];
        $english = fn (string $x) => trim(explode('/', $x)[0]); // "White / Wit"

        return [
            'registration' => strtoupper($f[$vin - 6]), 'description' => $english($f[$vin - 4]), 'make' => $f[$vin - 3], 'model' => $f[$vin - 2], 'colour' => $english($f[$vin - 1]),
            'vin' => strtoupper($f[$vin]), 'engine_code' => strtoupper($f[$vin + 1] ?? ''), 'licence_expiry' => checkdate($m ?: 13, $d, $y ?: 1) ? $f[$date] : null,
        ];
    }

    /** The same plate, however it is typed: "DKR 551 L" and "DKR551L". */
    public static function plain(string $plate): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $plate));
    }
}
