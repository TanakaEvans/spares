<?php

namespace Database\Factories;

use App\Models\GlAccount;
use App\Models\PayWay;
use Illuminate\Database\Eloquent\Factories\Factory;

/** A minimal PayWay for tests; each pins its own GL asset so numbers never clash. */
class PayWayFactory extends Factory
{
    protected $model = PayWay::class;

    public function definition(): array
    {
        $seq = static::sequenceNumber();
        $code = $seq['code'];
        $accountCode = (string) (11100 + $seq['index']);

        return [
            'code' => $code,
            'name' => 'Way '.$seq['index'],
            'method' => 'eft',
            'currency' => 'USD',
            'gl_account_id' => GlAccount::firstWhere('account_code', $accountCode)?->id
                ?? GlAccount::create([
                    'account_code' => $accountCode,
                    'name' => "Test wallet {$code}",
                    'plain_name' => "Test wallet {$code}",
                    'type' => 'asset',
                    'category' => 'current_asset',
                    'is_control_account' => false,
                    'normal_balance' => 'debit',
                    'is_active' => true,
                    'allow_direct_posting' => true,
                ])->id,
            'needs_reference' => false,
            'fiscal_type' => 'BankTransfer',
            'is_active' => true,
            'sort_order' => 100 + $seq['index'],
        ];
    }

    private static int $i = 0;

    private static function sequenceNumber(): array
    {
        $i = ++self::$i;

        return ['code' => 'way_'.$i, 'index' => $i];
    }
}
