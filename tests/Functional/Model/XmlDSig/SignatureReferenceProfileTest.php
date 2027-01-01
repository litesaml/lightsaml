<?php

namespace Tests\Functional\Model\XmlDSig;

use DOMDocument;
use DOMXPath;
use LightSaml\Context\Model\DeserializationContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Model\Protocol\Response;
use LightSaml\Model\XmlDSig\SignatureXmlReader;
use PHPUnit\Framework\Attributes\DataProvider;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\BaseTestCase;

/**
 * GHSA-r8pf-4g8g-mvmh: a Reference that is not a same-document reference to the signed element,
 * or that uses a transform outside the SAML profile, may digest nothing of the assertion. It must be
 * rejected by lightsaml itself, whatever the xmlseclibs version does with it.
 */
class SignatureReferenceProfileTest extends BaseTestCase
{
    private const ENVELOPED = '<ds:Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"/>';
    private const EXC_C14N = '<ds:Transform Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>';
    private const XPATH_FALSE = '<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>false()</ds:XPath></ds:Transform>';

    public function test_saml_profile_reference_is_accepted(): void
    {
        $reference = $this->reference('#_a', self::ENVELOPED . self::EXC_C14N, $this->realDigest());

        $this->assertTrue($this->signature($reference)->validate($this->publicKey()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function nonProfileReferenceProvider(): array
    {
        $std = self::ENVELOPED . self::EXC_C14N;

        return [
            'external URI' => ['https://example.invalid/x.xml#_a', $std],
            'relative URI' => ['other.xml', $std],
            'empty URI' => ['', $std],
        ];
    }

    #[DataProvider('nonProfileReferenceProvider')]
    public function test_non_fragment_reference_is_rejected(string $uri, string $transforms): void
    {
        $this->expectException(LightSamlSecurityException::class);
        $this->expectExceptionMessage(sprintf('Signature Reference URI "%s" is not a same-document reference to the signed element', $uri));

        $this->signature($this->reference($uri, $transforms, $this->voidDigest()))->validate($this->publicKey());
    }

    public function test_xpath_transform_is_rejected(): void
    {
        $this->expectException(LightSamlSecurityException::class);
        $this->expectExceptionMessage('Signature Reference transform "http://www.w3.org/TR/1999/REC-xpath-19991116" is not allowed');

        $reference = $this->reference('#_a', self::ENVELOPED . self::EXC_C14N . self::XPATH_FALSE, $this->voidDigest());
        $this->signature($reference)->validate($this->publicKey());
    }

    public function test_second_reference_is_rejected(): void
    {
        $this->expectException(LightSamlSecurityException::class);
        $this->expectExceptionMessage('Signature must contain exactly one Reference, found 2');

        $std = self::ENVELOPED . self::EXC_C14N;
        $references = $this->reference('#_a', $std, $this->realDigest()) . $this->reference('other.xml', $std, $this->voidDigest());
        $this->signature($references)->validate($this->publicKey());
    }

    private function reference(string $uri, string $transforms, string $digest): string
    {
        return '<ds:Reference URI="' . $uri . '"><ds:Transforms>' . $transforms . '</ds:Transforms>'
            . '<ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>'
            . '<ds:DigestValue>' . $digest . '</ds:DigestValue></ds:Reference>';
    }

    private function voidDigest(): string
    {
        return base64_encode(hash('sha256', '', true));
    }

    private function realDigest(): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($this->responseXml(''));
        $assertion = (new DOMXPath($doc))->query('//*[@ID="_a"]')->item(0);

        return base64_encode(hash('sha256', $assertion->C14N(true, false), true));
    }

    /**
     * Signs SignedInfo with the IdP key, as a signing oracle would, and returns the assertion signature reader.
     */
    private function signature(string $references): SignatureXmlReader
    {
        $signedInfo = '<ds:SignedInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">'
            . '<ds:CanonicalizationMethod Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>'
            . '<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"/>'
            . $references . '</ds:SignedInfo>';
        $doc = new DOMDocument();
        $doc->loadXML($signedInfo);
        openssl_sign($doc->documentElement->C14N(true, false), $value, file_get_contents(__DIR__ . '/../../../resources/web_saml.key'), OPENSSL_ALGO_SHA256);

        $signature = '<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#">' . $signedInfo
            . '<ds:SignatureValue>' . base64_encode($value) . '</ds:SignatureValue></ds:Signature>';

        $context = new DeserializationContext();
        $context->getDocument()->loadXML($this->responseXml($signature));
        $response = new Response();
        $response->deserialize($context->getDocument()->firstChild, $context);

        /** @var SignatureXmlReader $reader */
        $reader = $response->getFirstAssertion()->getSignature();

        return $reader;
    }

    private function responseXml(string $signature): string
    {
        return '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r" Version="2.0" IssueInstant="2026-12-13T00:00:00Z">'
            . '<saml:Issuer>https://idp.example.com</saml:Issuer>'
            . '<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'
            . '<saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-12-13T00:00:00Z"><saml:Issuer>https://idp.example.com</saml:Issuer>'
            . $signature
            . '<saml:Subject><saml:NameID>admin@example.com</saml:NameID></saml:Subject></saml:Assertion></samlp:Response>';
    }

    private function publicKey(): XMLSecurityKey
    {
        return KeyHelper::createPublicKey(X509Certificate::fromFile(__DIR__ . '/../../../resources/web_saml.crt'));
    }
}
