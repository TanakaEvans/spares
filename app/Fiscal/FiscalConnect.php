<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Fiscal\Zimbabwe\DeviceKey;
use App\Fiscal\Zimbabwe\FdmsClient;
use App\Fiscal\Zimbabwe\ZimraPlug;
use App\Models\Branch;
use App\Platform\Services\PlatformRules;
use App\Services\AuditLogService;
use App\Services\CountryService;
use App\Services\DocumentStampService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Connects a branch with ZIMRA: who is this, connect, start on a day (docs/product/15 §15.2). */
class FiscalConnect
{
    public function __construct(private readonly AuditLogService $audit, private readonly ZimraPlug $zimra, private readonly CountryService $country) {}

    /** Test or live is ours to decide: for one shop in the console, on a server of its own in config. */
    public function live(): bool
    {
        if (! config('tenancy.enabled')) {
            return (bool) config('fiscal.live');
        }

        return app(PlatformRules::class)->forShop(tenant()->getTenantKey(), 'fiscal_live') === '1';
    }

    /** The serial number of a device that is software: made here, the same each time for one branch. */
    public function serial(Branch $branch): string
    {
        return FiscalDevice::where('branch_id', $branch->id)->value('serial_no') ?? 'SP-'.strtoupper(substr(hash_hmac('sha256', "fiscal.{$branch->id}", DocumentStampService::key()), 0, 12));
    }

    /** Asked first, so the owner can say "yes, this is me". Nothing is stored. */
    public function whoIs(int $deviceNo, string $activationKey, string $serialNo, bool $live = false): array
    {
        $them = (new FdmsClient($deviceNo, $live))->verify($activationKey, $serialNo);

        return ['name' => $them['taxPayerName'], 'tin' => $them['taxPayerTIN'], 'vat' => $them['vatNumber'] ?? null, 'branch' => $them['deviceBranchName'],
            'address' => implode(', ', array_filter($them['deviceBranchAddress'] ?? [], is_string(...)))];
    }

    public function connect(Branch $branch, int $deviceNo, string $activationKey, string $serialNo, bool $live = false): FiscalDevice
    {
        $device = FiscalDevice::where('branch_id', $branch->id)->first();
        $testEnds = $device && ! $device->live && $live;
        if (! $testEnds && $device?->last_global_no > 0 && ($device->device_no !== $deviceNo || $device->live !== $live)) {
            throw new FiscalException("{$branch->name} has fiscal receipts of device {$device->device_no}. Ask us before you connect another one.");
        }
        $key = DeviceKey::make();
        $certificate = (new FdmsClient($deviceNo, $live))->register($activationKey, $key->request($serialNo, $deviceNo));
        if (! $key->owns($certificate)) {
            throw new RuntimeException('ZIMRA sent a certificate that does not belong to our key.');
        }
        if ($testEnds) {
            $this->endTest($device); // only now: the live office said yes
        }
        // Stored before anything else is asked: the activation key works only once.
        $device = FiscalDevice::updateOrCreate(['branch_id' => $branch->id], ['country' => 'ZW', 'device_no' => $deviceNo, 'serial_no' => $serialNo, 'live' => $live,
            'private_key' => $key->pem(), 'certificate' => $certificate, 'problem' => null, 'tries' => 0, 'next_try_at' => null, 'config_at' => null]);
        if (config('tenancy.enabled')) {
            tenant()->update(['fiscal' => true]); // fiscal:work visits this shop from now on
        }
        $this->audit->record('fiscal.connected', $branch, null, ['device' => $deviceNo, 'live' => $live]);
        $device->update($this->zimra->refresh($device));

        return $device;
    }

    /** @return array<int, string> the secret keys, only to move the shop to another server */
    public function keys(): array
    {
        return FiscalDevice::whereNotNull('certificate')->get()->mapWithKeys(fn (FiscalDevice $d) => [$d->id => $d->private_key])->all();
    }

    /** The shop came from another server, which locked the keys with its own. Its last number is asked again before anything is sent. */
    public function moved(array $keys): void
    {
        foreach (FiscalDevice::whereNotNull('certificate')->get() as $device) {
            $new = ['config_at' => null, 'next_try_at' => null, 'tries' => 0];
            if (isset($keys[$device->id])) {
                $new['private_key'] = (new FiscalDevice(['private_key' => $keys[$device->id]]))->getAttributes()['private_key']; // locked with the key of this server
            } else {
                try {
                    $device->private_key;
                } catch (DecryptException) {
                    $new['stopped_because'] = 'The key for fiscal receipts did not come with the shop from the other server. Ask us for help before you sell.';
                }
            }
            FiscalDevice::whereKey($device->id)->update($new); // not save(): that would first unlock the old one
        }
        if ($device ?? null) {
            config('tenancy.enabled') && tenant()?->update(['fiscal' => true]);
        }
    }

    /** The receipts of the test were never real: the live device begins with number 1. */
    private function endTest(FiscalDevice $device): void
    {
        DB::transaction(function () use ($device) {
            $count = $device->receipts()->count();
            DB::table('fiscal_messages')->where('fiscal_device_id', $device->id)->delete();
            DB::table('fiscal_receipts')->where('fiscal_device_id', $device->id)->orderByDesc('id')->delete();
            DB::table('fiscal_days')->where('fiscal_device_id', $device->id)->delete();
            $device->delete();
            $this->audit->record('fiscal.test_ended', $device->branch, null, ['device' => $device->device_no, 'receipts' => $count]);
        });
    }

    /** Someone looked at what was wrong: ask the tax office for the last number again and go on when it is ours. */
    public function recheck(FiscalDevice $device): void
    {
        if ($device->stopped_because && $this->zimra->lastNumber($device) <= $device->last_global_no) {
            $device->update(['stopped_because' => null, 'config_at' => null]);
            $this->audit->record('fiscal.goes_on', $device->branch, null, ['device' => $device->device_no]);
        }
    }

    /** A receipt that was signed but never saved, numbered or sent. */
    public function sample(FiscalDevice $device): FiscalReceipt
    {
        $rate = collect($device->config['applicableTaxes'])->max('taxPercent');
        $sale = new FiscalSale('SAMPLE', $this->country->fact('currency', 'USD', $device->country), [['name' => 'Sample part', 'hs' => '87083010', 'qty' => 2, 'total' => 23.10, 'vat' => empty($device->config['vatNumber']) ? 0 : $rate]], [['type' => 'Cash', 'amount' => 23.10]]);
        $at = now()->startOfSecond();
        $receipt = new FiscalReceipt($this->zimra->seal($device, $sale, 0, 0, $at, null) + ['counter' => 0, 'global_no' => 0, 'invoice_no' => 'SAMPLE', 'sealed_at' => $at]);

        return $receipt->setRelation('device', $device)->setRelation('day', new FiscalDay(['day_no' => 0]))->setRelation('original', null);
    }

    /** From this day on every sale of the branch is a fiscal sale. It cannot be moved once there are receipts. */
    public function startOn(FiscalDevice $device, Carbon $day): void
    {
        if ($device->last_global_no > 0) {
            throw new FiscalException('This branch already makes fiscal receipts.');
        }
        if (! app(FiscalChecks::class)->ready($device)) {
            throw new FiscalException('Some points of the list are still wrong. Put them right first.');
        }
        if ($day->lt(today())) {
            throw new FiscalException('Choose today or a later day.');
        }
        $device->update(['starts_on' => $day->toDateString()]);
        $this->audit->record('fiscal.starts', $device->branch, null, ['device' => $device->device_no, 'from' => $day->toDateString()]);
    }
}
