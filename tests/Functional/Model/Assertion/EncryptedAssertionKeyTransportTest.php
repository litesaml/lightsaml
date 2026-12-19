<?php

namespace Tests\Functional\Model\Assertion;

use LightSaml\Context\Model\DeserializationContext;
use LightSaml\Context\Model\SerializationContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\EncryptedAssertionReader;
use LightSaml\Model\Assertion\EncryptedAssertionWriter;
use LightSaml\Model\Assertion\Issuer;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\BaseTestCase;

/**
 * GHSA-39hg-wfcm-v4wv: xmlseclibs 3.x still decrypts RSA-1.5 key transport, so lightsaml must reject it itself.
 */
class EncryptedAssertionKeyTransportTest extends BaseTestCase
{
    private const RESOURCES = __DIR__ . '/../../../resources/';

    public function test_rsa_oaep_is_decrypted(): void
    {
        $this->assertSame('Assertion', $this->roundTrip(XMLSecurityKey::RSA_OAEP_MGF1P));
    }

    public function test_rsa_1_5_is_rejected(): void
    {
        $this->expectException(LightSamlSecurityException::class);
        $this->expectExceptionMessage("Key transport algorithm '" . XMLSecurityKey::RSA_1_5 . "' is not allowed");

        $this->roundTrip(XMLSecurityKey::RSA_1_5);
    }

    private function roundTrip(string $keyTransport): string
    {
        $assertion = (new Assertion())
            ->setId('_a')
            ->setIssueInstant(1766102400)
            ->setIssuer(new Issuer('https://idp.example.com'));

        $publicKey = new XMLSecurityKey($keyTransport, ['type' => 'public']);
        $publicKey->loadKey(X509Certificate::fromFile(self::RESOURCES . 'lightsaml-idp.crt')->toPem(), false, true);

        $writer = new EncryptedAssertionWriter(XMLSecurityKey::AES128_CBC, $keyTransport);
        $writer->encrypt($assertion, $publicKey);

        $serialization = new SerializationContext();
        $root = $serialization->getDocument()->createElement('root');
        $serialization->getDocument()->appendChild($root);
        $writer->serialize($root, $serialization);

        $context = new DeserializationContext();
        $context->getDocument()->loadXML($serialization->getDocument()->saveXML());
        $reader = new EncryptedAssertionReader();
        $reader->deserialize($context->getDocument()->documentElement->firstChild, $context);

        return $reader->decrypt(KeyHelper::createPrivateKey(self::RESOURCES . 'lightsaml-idp.key', '', true))->localName;
    }
}
