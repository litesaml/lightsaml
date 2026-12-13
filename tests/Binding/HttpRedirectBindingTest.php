<?php

namespace Tests\Binding;

use LightSaml\Binding\HttpRedirectBinding;
use LightSaml\Context\Profile\MessageContext;
use LightSaml\Error\LightSamlBindingException;
use LightSaml\Error\LightSamlMissingFactoryException;
use LightSaml\Model\Protocol\AuthnRequest;
use Nyholm\Psr7\Factory\Psr17Factory;
use Tests\BaseTestCase;

class HttpRedirectBindingTest extends BaseTestCase
{
    public function test_send_throws_when_factory_not_set(): void
    {
        $this->expectException(LightSamlMissingFactoryException::class);
        $this->expectExceptionMessage('ResponseFactory must be provided to use send()');

        $binding = new HttpRedirectBinding();
        $context = new MessageContext();
        $context->setMessage((new AuthnRequest())->setDestination('https://idp.example.com/sso'));

        $binding->send($context);
    }

    public function test__receive_throws_when_no_message(): void
    {
        $this->expectExceptionMessage("Missing SAMLRequest or SAMLResponse parameter");
        $this->expectException(LightSamlBindingException::class);
        $factory = new Psr17Factory();
        $request = $factory->createServerRequest('GET', '/');

        $binding = new HttpRedirectBinding();

        $messageContext = new MessageContext();

        $binding->receive($request, $messageContext);
    }

    public function test_receive_rejects_empty_signature_parameter(): void
    {
        $this->expectException(LightSamlBindingException::class);
        $this->expectExceptionMessage('Empty Signature parameter');

        $xml = '<samlp:LogoutRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"'
            . ' ID="_x" Version="2.0" IssueInstant="2026-01-01T00:00:00Z"><saml:Issuer>https://idp.example.com</saml:Issuer></samlp:LogoutRequest>';
        $query = 'SAMLRequest=' . rawurlencode(base64_encode(gzdeflate($xml)))
            . '&SigAlg=' . rawurlencode('http://www.w3.org/2001/04/xmldsig-more#rsa-sha256')
            . '&Signature=';
        $request = (new Psr17Factory())->createServerRequest('GET', 'https://sp.example.com/slo?' . $query);

        (new HttpRedirectBinding())->receive($request, new MessageContext());
    }
}
