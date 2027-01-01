<?php

namespace Tests\Functional\Model\Metadata;

use LightSaml\Context\Model\SerializationContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlSecurityException;
use LightSaml\Model\Metadata\EntitiesDescriptor;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Model\Metadata\IdpSsoDescriptor;
use LightSaml\Model\Metadata\SingleSignOnService;
use LightSaml\Model\XmlDSig\SignatureWriter;
use LightSaml\Model\XmlDSig\SignatureXmlReader;
use LightSaml\SamlConstants;
use Tests\BaseTestCase;

class SignedEntitiesDescriptorTest extends BaseTestCase
{
    public function test_signature_covers_the_entities(): void
    {
        $loaded = EntitiesDescriptor::loadXml($this->signedXml());

        $this->assertCount(2, $loaded->getAllEntityDescriptors());
        $this->assertTrue($this->validate($loaded));
    }

    public function test_signature_is_invalid_when_an_entity_is_modified(): void
    {
        $this->expectException(LightSamlSecurityException::class);

        $this->validate(EntitiesDescriptor::loadXml(str_replace('https://idp1.com/sso', 'https://evil.com/sso', $this->signedXml())));
    }

    private function validate(EntitiesDescriptor $descriptor): bool
    {
        $signature = $descriptor->getSignature();
        $this->assertInstanceOf(SignatureXmlReader::class, $signature);

        return $signature->validate(KeyHelper::createPublicKey($this->certificate()));
    }

    private function signedXml(): string
    {
        $nested = (new EntitiesDescriptor())->addItem($this->entity('https://idp2.com'));
        $descriptor = (new EntitiesDescriptor())
            ->setID('_federation')
            ->addItem($this->entity('https://idp1.com'))
            ->addItem($nested)
            ->setSignature(new SignatureWriter($this->certificate(), KeyHelper::createPrivateKey(__DIR__ . '/../../../resources/saml.pem', '', true)));

        $context = new SerializationContext();
        $descriptor->serialize($context->getDocument(), $context);

        return (string) $context->getDocument()->saveXML();
    }

    private function entity(string $entityId): EntityDescriptor
    {
        $idp = (new IdpSsoDescriptor())->addSingleSignOnService(new SingleSignOnService($entityId . '/sso', SamlConstants::BINDING_SAML2_HTTP_REDIRECT));

        return (new EntityDescriptor($entityId))->addItem($idp);
    }

    private function certificate(): X509Certificate
    {
        return X509Certificate::fromFile(__DIR__ . '/../../../resources/saml.crt');
    }
}
