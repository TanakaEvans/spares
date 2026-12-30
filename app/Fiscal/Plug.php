<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use Carbon\CarbonInterface;

/**
 * What a country must be able to do. seal() and close() work without internet;
 * the others talk to the tax office and throw when it says no or is not there.
 */
interface Plug
{
    /** @return array{type:string, currency:string, total:string, message:array, hash:string, signature:string, qr_url:string, qr_code:string} */
    public function seal(FiscalDevice $device, FiscalSale $sale, int $globalNo, int $counter, CarbonInterface $at, ?string $previousHash): array;

    /** The signed report of a day. @return array what closeDay() sends */
    public function close(FiscalDevice $device, FiscalDay $day): array;

    /** The longest a day may be open, in hours. */
    public function longestDay(FiscalDevice $device): int;

    /** The settings from the tax office, for fiscal_devices. */
    public function refresh(FiscalDevice $device): array;

    /** The last receipt number that the tax office has. */
    public function lastNumber(FiscalDevice $device): int;

    public function sendOpening(FiscalDevice $device, FiscalDay $day): array;

    /** @return array{answer_no:?int, answer:array, problem:?string} */
    public function sendReceipt(FiscalDevice $device, FiscalReceipt $receipt): array;

    public function sendClosing(FiscalDevice $device, FiscalDay $day): array;

    /** @return array{done:bool, problem:?string, answer:array} */
    public function dayStatus(FiscalDevice $device, FiscalDay $day): array;
}
