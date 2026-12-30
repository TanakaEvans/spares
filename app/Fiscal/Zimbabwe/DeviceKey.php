<?php

namespace App\Fiscal\Zimbabwe;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The secret key of one fiscal device (specification 7.2, chapters 3 and 12).
 * It is made here, never leaves this server, and is stored only encrypted.
 */
class DeviceKey
{
    private function __construct(private readonly OpenSSLAsymmetricKey $key) {}

    /** NIST P-256, one of the two kinds that ZIMRA accepts. */
    public static function make(): self
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'config' => self::config()]);

        return new self($key ?: throw self::failed('make a key'));
    }

    public static function fromPem(string $pem): self
    {
        return new self(openssl_pkey_get_private($pem) ?: throw self::failed('read the key'));
    }

    /** For storing: the caller encrypts it. */
    public function pem(): string
    {
        openssl_pkey_export($this->key, $pem, null, ['config' => self::config()]) ?: throw self::failed('write the key');

        return $pem;
    }

    /** The request for a certificate: only our name for the device goes to ZIMRA, never the key. */
    public function request(string $serialNo, int $deviceId): string
    {
        $key = $this->key;
        $request = openssl_csr_new(['commonName' => self::commonName($serialNo, $deviceId)], $key, ['digest_alg' => 'sha256', 'config' => self::config()])
            ?: throw self::failed('write the request');
        openssl_csr_export($request, $pem) ?: throw self::failed('write the request');

        return $pem;
    }

    public static function commonName(string $serialNo, int $deviceId): string
    {
        return sprintf('ZIMRA-%s-%010d', $serialNo, $deviceId);
    }

    public function sign(string $line): string
    {
        openssl_sign($line, $signature, $this->key, OPENSSL_ALGO_SHA256) ?: throw self::failed('sign');

        return base64_encode($signature);
    }

    /** @param string $public a certificate or public key */
    public static function verifies(string $line, string $signature, string $public): bool
    {
        return openssl_verify($line, (string) base64_decode($signature), $public, OPENSSL_ALGO_SHA256) === 1;
    }

    /** Does this certificate belong to this key? */
    public function owns(string $certificate): bool
    {
        return openssl_x509_check_private_key($certificate, $this->key);
    }

    /** Windows has no openssl.cnf in the usual place, so we bring the little that is needed. */
    private static function config(): string
    {
        return __DIR__.'/openssl.cnf';
    }

    private static function failed(string $what): RuntimeException
    {
        $why = [];
        while ($line = openssl_error_string()) {
            $why[] = $line;
        }

        return new RuntimeException("OpenSSL could not {$what}: ".implode('; ', $why));
    }
}
