<?php

namespace Tests\Functional\Model\XmlDSig;

use DOMDocument;
use DOMElement;
use DOMXPath;
use LightSaml\Context\Model\DeserializationContext;
use LightSaml\Context\Model\SerializationContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Helper;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Protocol\Response;
use LightSaml\Model\XmlDSig\SignatureWriter;
use LightSaml\Model\XmlDSig\SignatureXmlReader;
use LightSaml\SamlConstants;
use phpseclib3\Crypt\PublicKeyLoader as PublicKeyLoader3;
use phpseclib3\Crypt\RSA as RSA3;
use phpseclib4\Crypt\PublicKeyLoader as PublicKeyLoader4;
use phpseclib4\Crypt\RSA as RSA4;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\BaseTestCase;

/**
 * xmlseclibs 5 only accepts SHA-2 signatures and digests by default, and only its own signature
 * key types. lightsaml keeps accepting RSA-SHA1, SHA-1 digests and RSA-PSS with xmlseclibs 4 and 5.
 */
class SignatureAlgorithmAllowlistTest extends BaseTestCase
{
    public function test_rsa_sha1_signature_with_sha1_digest_is_accepted(): void
    {
        $xml = $this->buildSignedResponseXml(XMLSecurityKey::RSA_SHA1, XMLSecurityDSig::SHA1);
        $this->assertStringContainsString(XMLSecurityKey::RSA_SHA1, $xml);
        $this->assertStringContainsString(XMLSecurityDSig::SHA1, $xml);

        $this->assertTrue($this->deserializeSignature($xml)->validate(KeyHelper::createPublicKey($this->getCertificate())));
    }

    public function test_rsa_sha512_signature_with_sha512_digest_is_accepted(): void
    {
        $xml = $this->buildSignedResponseXml(XMLSecurityKey::RSA_SHA512, XMLSecurityDSig::SHA512);

        $this->assertTrue($this->deserializeSignature($xml)->validate(KeyHelper::createPublicKey($this->getCertificate())));
    }

    public function test_rsa_pss_signature_is_accepted(): void
    {
        $xml = $this->resignWithRsaPss($this->buildSignedResponseXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256));
        $sig = $this->deserializeSignature($xml);

        $this->assertSame(SamlConstants::RSA_PSS, $sig->getAlgorithm());
        $this->assertTrue($sig->validate(KeyHelper::createPublicKey($this->getCertificate())));
    }

    public function test_tampered_rsa_pss_signature_is_rejected(): void
    {
        $xml = $this->resignWithRsaPss($this->buildSignedResponseXml(XMLSecurityKey::RSA_SHA256, XMLSecurityDSig::SHA256), 'tampered');
        $sig = $this->deserializeSignature($xml);

        $this->expectException(LightSamlSecurityException::class);
        $this->expectExceptionMessage('Unable to verify Signature');

        $sig->validate(KeyHelper::createPublicKey($this->getCertificate()));
    }

    private function buildSignedResponseXml(string $signatureAlgorithm, string $digestAlgorithm): string
    {
        $privateKey = KeyHelper::createPrivateKey(__DIR__ . '/../../../resources/web_saml.key', null, true, $signatureAlgorithm);

        $response = (new Response())
            ->setID(Helper::generateID())
            ->setIssuer(new Issuer('https://idp.example.com'))
            ->addAssertion(
                (new Assertion())
                    ->setId(Helper::generateID())
                    ->setIssuer(new Issuer('https://idp.example.com'))
                    ->setSignature(new SignatureWriter($this->getCertificate(), $privateKey, $digestAlgorithm))
            );

        $serCtx = new SerializationContext();
        $response->serialize($serCtx->getDocument(), $serCtx);

        return $serCtx->getDocument()->saveXML();
    }

    /**
     * Switches the SignatureMethod to RSA-PSS (SHA-256) and signs the canonicalized SignedInfo again.
     * The Reference digest does not cover SignedInfo, so it stays valid.
     */
    private function resignWithRsaPss(string $xml, ?string $signedData = null): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($xml);
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('ds', SamlConstants::NS_XMLDSIG);

        /** @var DOMElement $signatureMethod */
        $signatureMethod = $xp->query('//ds:SignedInfo/ds:SignatureMethod')->item(0);
        $signatureMethod->setAttribute('Algorithm', SamlConstants::RSA_PSS);

        $signedInfo = $xp->query('//ds:SignedInfo')->item(0)->C14N(true, false);

        // phpseclib 3 and 4 share this API but differ in root namespace.
        $isPhpseclib4 = class_exists(RSA4::class);
        $loaderClass = $isPhpseclib4 ? PublicKeyLoader4::class : PublicKeyLoader3::class;
        $rsaClass = $isPhpseclib4 ? RSA4::class : RSA3::class;

        /** @var RSA3|RSA4 $key */
        $key = $loaderClass::load(file_get_contents(__DIR__ . '/../../../resources/web_saml.key'));
        $signature = $key
            ->withPadding($rsaClass::SIGNATURE_PSS)
            ->withHash('sha256')
            ->withMGFHash('sha256')
            ->withSaltLength(32)
            ->sign($signedData ?? $signedInfo);

        $xp->query('//ds:SignatureValue')->item(0)->textContent = base64_encode($signature);

        return $doc->saveXML();
    }

    private function deserializeSignature(string $xml): SignatureXmlReader
    {
        $desCtx = new DeserializationContext();
        $desCtx->getDocument()->loadXML($xml);
        $response = new Response();
        $response->deserialize($desCtx->getDocument(), $desCtx);

        /** @var SignatureXmlReader $sig */
        $sig = $response->getAllAssertions()[0]->getSignature();

        return $sig;
    }

    private function getCertificate(): X509Certificate
    {
        return X509Certificate::fromFile(__DIR__ . '/../../../resources/web_saml.crt');
    }
}
