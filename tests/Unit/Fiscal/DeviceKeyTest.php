<?php

namespace Tests\Unit\Fiscal;

use App\Fiscal\Zimbabwe\DeviceKey;
use PHPUnit\Framework\TestCase;

class DeviceKeyTest extends TestCase
{
    public function test_the_request_has_only_the_name_zimra_wants_and_the_right_kind_of_key(): void
    {
        $key = DeviceKey::make();
        $request = $key->request('SP-0042', 187);
        $this->assertSame(['commonName' => 'ZIMRA-SP-0042-0000000187'], openssl_csr_get_subject($request, false));
        $details = openssl_pkey_get_details(openssl_csr_get_public_key($request));
        $this->assertSame(['prime256v1', OPENSSL_KEYTYPE_EC], [$details['ec']['curve_name'], $details['type']]);
        $this->assertStringNotContainsString('PRIVATE', $request);
    }

    public function test_a_stored_key_signs_the_same_and_a_changed_line_or_another_key_does_not_pass(): void
    {
        $key = DeviceKey::make();
        $public = openssl_pkey_get_details(openssl_csr_get_public_key($key->request('SP-1', 1)))['key'];
        $signature = DeviceKey::fromPem($key->pem())->sign('321FISCALINVOICE');
        $this->assertTrue(DeviceKey::verifies('321FISCALINVOICE', $signature, $public));
        $this->assertFalse(DeviceKey::verifies('321FISCALINVOICF', $signature, $public));
        $this->assertFalse(DeviceKey::verifies('321FISCALINVOICE', DeviceKey::make()->sign('321FISCALINVOICE'), $public));
    }
}
