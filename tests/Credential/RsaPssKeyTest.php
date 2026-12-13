<?php

namespace Tests\Credential;

use LightSaml\Credential\RsaPssKey;
use phpseclib3\Crypt\RSA as RSA3;
use phpseclib4\Crypt\RSA as RSA4;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BaseTestCase;

class RsaPssKeyTest extends BaseTestCase
{
    /** @return class-string<RSA3>|class-string<RSA4> */
    private static function rsaClass(): string
    {
        return class_exists(RSA4::class) ? RSA4::class : RSA3::class;
    }

    /** @return array<string, array{string}> */
    public static function hash_provider(): array
    {
        return [
            'SHA256' => ['SHA256'],
            'SHA384' => ['SHA384'],
            'SHA512' => ['SHA512'],
        ];
    }

    #[DataProvider('hash_provider')]
    public function test_verifies_rsa_pss_signature(string $hash): void
    {
        $digest = strtolower($hash);
        $rsaClass = self::rsaClass();
        $private = $rsaClass::createKey(2048);
        $data = 'the-canonicalized-signed-info';

        $signature = $private
            ->withPadding($rsaClass::SIGNATURE_PSS)
            ->withHash($digest)
            ->withMGFHash($digest)
            ->withSaltLength(strlen(hash($digest, '', true)))
            ->sign($data);

        $key = new RsaPssKey($hash);
        $key->loadKey((string) $private->getPublicKey());

        $this->assertSame(1, $key->verifySignature($data, $signature));
        $this->assertSame(0, $key->verifySignature($data, substr($signature, 0, -1) . ($signature[-1] ^ "\x01")));
        $this->assertSame(0, $key->verifySignature('tampered', $signature));
    }

    public function test_wrong_digest_does_not_verify(): void
    {
        $rsaClass = self::rsaClass();
        $private = $rsaClass::createKey(2048);
        $data = 'payload';

        $signature = $private
            ->withPadding($rsaClass::SIGNATURE_PSS)
            ->withHash('sha512')
            ->withMGFHash('sha512')
            ->withSaltLength(64)
            ->sign($data);

        $key = new RsaPssKey('SHA256');
        $key->loadKey((string) $private->getPublicKey());

        $this->assertSame(0, $key->verifySignature($data, $signature));
    }
}
