<?php

namespace Tests\Binding;

use LightSaml\Binding\HttpRedirectBinding;
use LightSaml\Context\Profile\MessageContext;
use LightSaml\Error\LightSamlBindingException;
use Symfony\Component\HttpFoundation\Request;
use Tests\BaseTestCase;

class HttpRedirectBindingTest extends BaseTestCase
{
    public function test__receive_throws_when_no_message()
    {
        $this->expectExceptionMessage("Missing SAMLRequest or SAMLResponse parameter");
        $this->expectException(LightSamlBindingException::class);
        $request = new Request();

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
