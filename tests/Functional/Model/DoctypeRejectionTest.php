<?php

namespace Tests\Functional\Model;

use LightSaml\Context\Model\DeserializationContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Error\LightSamlXmlException;
use LightSaml\Model\Metadata\EntitiesDescriptor;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Model\Metadata\Metadata;
use LightSaml\Model\Protocol\Response;
use LightSaml\Model\Protocol\SamlMessage;
use LightSaml\Model\XmlDSig\SignatureXmlReader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BaseTestCase;

/**
 * GHSA-9wcx-p7hr-f935: an entity reference in an ID attribute is resolved by getAttribute() but not by the
 * XPath lookup of the signed element. xmlseclibs 3.x accepts a DOCTYPE, so lightsaml must reject it itself.
 */
class DoctypeRejectionTest extends BaseTestCase
{
    private const DOCTYPE = '<!DOCTYPE r [<!ENTITY e "_a">]>';
    private const ENTITY = '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://idp.example.com" ID="&e;"/>';
    private const ENTITIES = '<md:EntitiesDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" ID="&e;"/>';

    /**
     * @return array<string, array{callable}>
     */
    public static function loaderProvider(): array
    {
        return [
            'message' => [static fn () => SamlMessage::fromXML(self::DOCTYPE . self::response(), new DeserializationContext())],
            'message, leading comment' => [static fn () => SamlMessage::fromXML('<!--c-->' . self::DOCTYPE . self::response(), new DeserializationContext())],
            'metadata' => [static fn () => Metadata::fromXML(self::DOCTYPE . self::ENTITY, new DeserializationContext())],
            'EntityDescriptor' => [static fn () => EntityDescriptor::loadXml(self::DOCTYPE . self::ENTITY)],
            'EntitiesDescriptor' => [static fn () => EntitiesDescriptor::loadXml(self::DOCTYPE . self::ENTITIES)],
        ];
    }

    #[DataProvider('loaderProvider')]
    public function test_doctype_is_rejected_when_loading(callable $load): void
    {
        $this->expectException(LightSamlXmlException::class);
        $this->expectExceptionMessage('DOCTYPE is not allowed');

        $load();
    }

    public function test_doctype_is_rejected_when_validating_signature_of_preloaded_document(): void
    {
        $context = new DeserializationContext();
        $context->getDocument()->loadXML(self::DOCTYPE . self::response());
        $response = new Response();
        $response->deserialize($context->getDocument()->documentElement, $context);
        /** @var SignatureXmlReader $signature */
        $signature = $response->getFirstAssertion()->getSignature();

        $this->expectException(LightSamlSecurityException::class);
        $this->expectExceptionMessage('DOCTYPE is not allowed');

        $signature->validate(
            KeyHelper::createPublicKey(X509Certificate::fromFile(__DIR__ . '/../../resources/web_saml.crt'))
        );
    }

    private static function response(): string
    {
        return '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r" Version="2.0" IssueInstant="2026-12-13T00:00:00Z">'
            . '<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'
            . '<saml:Assertion ID="&e;" Version="2.0" IssueInstant="2026-12-13T00:00:00Z"><saml:Issuer>https://idp.example.com</saml:Issuer>'
            . '<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:SignedInfo>'
            . '<ds:CanonicalizationMethod Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>'
            . '<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"/>'
            . '<ds:Reference URI="#_a"><ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/><ds:DigestValue>AA==</ds:DigestValue></ds:Reference>'
            . '</ds:SignedInfo><ds:SignatureValue>AA==</ds:SignatureValue></ds:Signature>'
            . '</saml:Assertion></samlp:Response>';
    }
}
