<?php

namespace Tests\Functional\Binding;

use LightSaml\Binding\HttpRedirectBinding;
use LightSaml\Context\Profile\MessageContext;
use LightSaml\Credential\KeyHelper;
use LightSaml\Credential\X509Certificate;
use LightSaml\Error\LightSamlBindingException;
use LightSaml\Model\Protocol\LogoutResponse;
use LightSaml\Model\Protocol\SamlMessage;
use LightSaml\Model\XmlDSig\SignatureStringReader;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use Tests\BaseTestCase;

/**
 * The HTTP-Redirect signature must cover the message that is parsed (GHSA-9pqw-3434-5p84).
 */
class HttpRedirectBindingSignedQueryTest extends BaseTestCase
{
    private const IDP = 'https://idp.example.com';

    public function test_legitimately_signed_message_is_accepted(): void
    {
        $message = $this->receive($this->signedLogoutResponseQuery());

        $this->assertInstanceOf(LogoutResponse::class, $message);
        $signature = $message->getSignature();
        $this->assertInstanceOf(SignatureStringReader::class, $signature);
        $this->assertTrue($signature->validate($this->publicKey()));
    }

    public function test_forged_saml_request_in_front_of_signed_saml_response_is_rejected(): void
    {
        $this->expectException(LightSamlBindingException::class);
        $this->expectExceptionMessage('Request must not contain both SAMLRequest and SAMLResponse parameters');

        $this->receive('SAMLRequest=' . $this->encode($this->forgedLogoutRequest()) . '&' . $this->signedLogoutResponseQuery());
    }

    public function test_forged_saml_request_after_signed_saml_response_is_rejected(): void
    {
        $this->expectException(LightSamlBindingException::class);
        $this->expectExceptionMessage('Request must not contain both SAMLRequest and SAMLResponse parameters');

        $this->receive($this->signedLogoutResponseQuery() . '&SAMLRequest=' . $this->encode($this->forgedLogoutRequest()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function duplicateParameterProvider(): array
    {
        return [
            'SAMLResponse' => ['SAMLResponse'],
            'RelayState' => ['RelayState'],
            'SigAlg' => ['SigAlg'],
            'Signature' => ['Signature'],
        ];
    }

    #[DataProvider('duplicateParameterProvider')]
    public function test_duplicate_signature_parameter_is_rejected(string $name): void
    {
        $this->expectException(LightSamlBindingException::class);
        $this->expectExceptionMessage(sprintf('Duplicate %s parameter', $name));

        $this->receive($name . '=x&' . $this->signedLogoutResponseQuery('relay'));
    }

    private function signedLogoutResponseQuery(?string $relayState = null): string
    {
        $legit = '<samlp:LogoutResponse xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"'
            . ' ID="_legit" Version="2.0" IssueInstant="2026-01-01T00:00:00Z" Destination="https://sp.example.com/slo">'
            . '<saml:Issuer>' . self::IDP . '</saml:Issuer>'
            . '<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'
            . '</samlp:LogoutResponse>';

        $signed = 'SAMLResponse=' . $this->encode($legit)
            . (null === $relayState ? '' : '&RelayState=' . rawurlencode($relayState))
            . '&SigAlg=' . rawurlencode(XMLSecurityKey::RSA_SHA256);
        openssl_sign($signed, $signature, file_get_contents(__DIR__ . '/../../resources/web_saml.key'), OPENSSL_ALGO_SHA256);

        return $signed . '&Signature=' . rawurlencode(base64_encode($signature));
    }

    private function forgedLogoutRequest(): string
    {
        return '<samlp:LogoutRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"'
            . ' ID="_forged" Version="2.0" IssueInstant="2026-01-01T00:00:00Z" Destination="https://sp.example.com/slo">'
            . '<saml:Issuer>' . self::IDP . '</saml:Issuer><saml:NameID>victim@example.com</saml:NameID>'
            . '</samlp:LogoutRequest>';
    }

    private function encode(string $xml): string
    {
        return rawurlencode(base64_encode(gzdeflate($xml)));
    }

    private function receive(string $query): SamlMessage
    {
        $request = (new Psr17Factory())->createServerRequest('GET', 'https://sp.example.com/slo?' . $query);
        $context = new MessageContext();
        (new HttpRedirectBinding())->receive($request, $context);

        return $context->getMessage();
    }

    private function publicKey(): XMLSecurityKey
    {
        return KeyHelper::createPublicKey(X509Certificate::fromFile(__DIR__ . '/../../resources/web_saml.crt'));
    }
}
