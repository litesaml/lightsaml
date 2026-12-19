<?php

namespace Tests\Functional\Action;

use LightSaml\Action\Assertion\Inbound\InResponseToValidatorAction;
use LightSaml\Action\Assertion\Inbound\KnownAssertionIssuerAction;
use LightSaml\Action\CompositeAction;
use LightSaml\Action\Profile\Inbound\Message\EntityIdFromMessageIssuerAction;
use LightSaml\Action\Profile\Inbound\Response\AssertionAction;
use LightSaml\Context\Profile\ProfileContext;
use LightSaml\Error\LightSamlContextException;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Assertion\SubjectConfirmation;
use LightSaml\Model\Assertion\SubjectConfirmationData;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Model\Protocol\Response;
use LightSaml\State\Request\RequestState;
use LightSaml\State\Request\RequestStateParameters;
use LightSaml\Store\EntityDescriptor\FixedEntityDescriptorStore;
use LightSaml\Store\Request\RequestStateArrayStore;
use Psr\Log\NullLogger;
use Tests\BaseTestCase;

/**
 * GHSA-gqhq-rqf9-wj67: the session is attributed to the Response issuer, which is not authenticated when the
 * Response is not signed, so every assertion must come from that same IdP and from the IdP the request was sent to.
 */
class CrossIdpAssertionTest extends BaseTestCase
{
    private const IDP_A = 'https://idp-a.example.com';
    private const IDP_B = 'https://idp-b.example.com';
    private const REQUEST_ID = '_request_to_idp_a';

    public function test_accepts_assertion_of_response_issuer(): void
    {
        $this->process(self::IDP_A, [$this->assertion(self::IDP_A, self::REQUEST_ID)]);

        $this->addToAssertionCount(1);
    }

    public function test_rejects_assertion_of_another_known_idp(): void
    {
        $this->expectException(LightSamlContextException::class);
        $this->expectExceptionMessage("Assertion issuer 'https://idp-b.example.com' does not match response party 'https://idp-a.example.com'");

        $this->process(self::IDP_A, [$this->assertion(self::IDP_B)]);
    }

    public function test_rejects_second_assertion_of_another_known_idp(): void
    {
        $this->expectException(LightSamlContextException::class);
        $this->expectExceptionMessage("Assertion issuer 'https://idp-b.example.com' does not match response party 'https://idp-a.example.com'");

        $this->process(self::IDP_A, [$this->assertion(self::IDP_A), $this->assertion(self::IDP_B)]);
    }

    public function test_rejects_assertion_answering_a_request_sent_to_another_idp(): void
    {
        $this->expectException(LightSamlContextException::class);
        $this->expectExceptionMessage('AuthnRequest with id "_request_to_idp_a" sent to party "https://idp-a.example.com" but Assertion for that request issued by party "https://idp-b.example.com"');

        $this->process(self::IDP_B, [$this->assertion(self::IDP_B, self::REQUEST_ID)]);
    }

    /**
     * @param Assertion[] $assertions
     */
    private function process(string $responseIssuer, array $assertions): void
    {
        $response = new Response();
        $response->setIssuer(new Issuer($responseIssuer));
        foreach ($assertions as $assertion) {
            $response->addAssertion($assertion);
        }

        $context = new ProfileContext('test', ProfileContext::ROLE_SP);
        $context->getInboundContext()->setMessage($response);

        $requestState = new RequestState(self::REQUEST_ID);
        $requestState->getParameters()->set(RequestStateParameters::PARTY, self::IDP_A);
        $requestStore = new RequestStateArrayStore();
        $requestStore->set($requestState);

        $idpStore = new FixedEntityDescriptorStore();
        $idpStore->add(new EntityDescriptor(self::IDP_A));
        $idpStore->add(new EntityDescriptor(self::IDP_B));

        $logger = new NullLogger();
        (new EntityIdFromMessageIssuerAction($logger))->execute($context);
        (new AssertionAction($logger, new CompositeAction([
            new InResponseToValidatorAction($logger, $requestStore),
            new KnownAssertionIssuerAction($logger, $idpStore),
        ])))->execute($context);
    }

    private function assertion(string $issuer, ?string $inResponseTo = null): Assertion
    {
        $confirmation = new SubjectConfirmation();
        $confirmation->setSubjectConfirmationData(new SubjectConfirmationData());
        if (null !== $inResponseTo) {
            $confirmation->getSubjectConfirmationData()->setInResponseTo($inResponseTo);
        }
        $subject = new Subject();
        $subject->addSubjectConfirmation($confirmation);

        $assertion = new Assertion();
        $assertion->setIssuer(new Issuer($issuer));
        $assertion->setSubject($subject);

        return $assertion;
    }
}
