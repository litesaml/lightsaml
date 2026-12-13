<?php

namespace Tests\Functional\Model\Assertion;

use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\EncryptedAssertionReader;
use LightSaml\Model\Assertion\EncryptedAssertionWriter;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Context\DeserializationContext;
use LightSaml\Model\Context\SerializationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\BaseTestCase;

/**
 * xmlseclibs 5 only decrypts AES-GCM data by default. lightsaml keeps decrypting AES-CBC,
 * which most identity providers still use, with xmlseclibs 4 and 5.
 */
class EncryptionAlgorithmAllowlistTest extends BaseTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function algorithmProvider(): iterable
    {
        // EncryptedElementWriter only writes RSA-OAEP-MGF1P and RSA-1.5 key transport.
        foreach ([XMLSecurityKey::AES128_CBC, XMLSecurityKey::AES256_CBC, XMLSecurityKey::AES128_GCM, XMLSecurityKey::AES256_GCM] as $data) {
            yield basename($data) => [$data, XMLSecurityKey::RSA_OAEP_MGF1P];
        }
    }

    #[DataProvider('algorithmProvider')]
    public function test_decrypts_assertion(string $blockEncryptionAlgorithm, string $keyTransportEncryption): void
    {
        $assertion = new Assertion();
        $assertion->setId('_assertion');
        $assertion->setIssuer(new Issuer('https://idp.example.com'));

        $writer = new EncryptedAssertionWriter($blockEncryptionAlgorithm, $keyTransportEncryption);
        $writer->encrypt($assertion, KeyHelper::createPublicKey(X509Certificate::fromFile(__DIR__ . '/../../../resources/web_saml.crt')));

        $serialized = new SerializationContext();
        $writer->serialize($serialized->getDocument(), $serialized);
        $xml = $serialized->getDocument()->saveXML();
        $this->assertStringContainsString($blockEncryptionAlgorithm, $xml);
        $this->assertStringContainsString($keyTransportEncryption, $xml);

        $context = new DeserializationContext();
        $context->getDocument()->loadXML($xml);
        $reader = new EncryptedAssertionReader();
        $reader->deserialize($context->getDocument()->firstChild, $context);

        $privateKey = KeyHelper::createPrivateKey(__DIR__ . '/../../../resources/web_saml.key', null, true);

        $this->assertSame('_assertion', $reader->decryptAssertion($privateKey, new DeserializationContext())->getId());
    }
}
