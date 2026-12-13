<?php

namespace Tests\Functional\Action;

use LightSaml\Action\Assertion\Inbound\RecipientValidatorAction;
use LightSaml\Action\Profile\Inbound\Message\DestinationValidatorResponseAction;
use LightSaml\Context\Profile\AssertionContext;
use LightSaml\Context\Profile\ProfileContext;
use LightSaml\Error\LightSamlContextException;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\AuthnStatement;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Assertion\SubjectConfirmation;
use LightSaml\Model\Assertion\SubjectConfirmationData;
use LightSaml\Model\Metadata\AssertionConsumerService;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Model\Metadata\SingleLogoutService;
use LightSaml\Model\Metadata\SpSsoDescriptor;
use LightSaml\Model\Protocol\Response;
use LightSaml\Profile\Profiles;
use LightSaml\Resolver\Endpoint\BindingEndpointResolver;
use LightSaml\Resolver\Endpoint\CompositeEndpointResolver;
use LightSaml\Resolver\Endpoint\EndpointResolverInterface;
use LightSaml\SamlConstants;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\BaseTestCase;

/**
 * GHSA-82pp-g34w-xv25: the Recipient and Destination checks must compare the URL with the own
 * endpoints, whatever endpoint resolver is injected. BindingEndpointResolver, the only resolver
 * shipped from 5.0.0 to 6.2.1, ignores the location, so both checks accepted any URL.
 */
class OwnEndpointLocationCheckTest extends BaseTestCase
{
    private const ACS = 'https://sp.example.com/acs';
    private const SLO = 'https://sp.example.com/slo';

    /**
     * @return array<string, array{EndpointResolverInterface}>
     */
    public static function resolverProvider(): array
    {
        return [
            'BindingEndpointResolver' => [new BindingEndpointResolver()],
            'default CompositeEndpointResolver' => [CompositeEndpointResolver::createDefault()],
        ];
    }

    #[DataProvider('resolverProvider')]
    public function test_recipient_matching_own_acs_is_accepted(EndpointResolverInterface $resolver): void
    {
        (new RecipientValidatorAction(new NullLogger(), $resolver))->execute($this->assertionContext(self::ACS));
        $this->addToAssertionCount(1);
    }

    #[DataProvider('resolverProvider')]
    public function test_recipient_of_another_service_provider_is_rejected(EndpointResolverInterface $resolver): void
    {
        $this->expectException(LightSamlContextException::class);
        $this->expectExceptionMessage("Recipient 'https://other-sp.example.com/acs' does not match SP descriptor");

        (new RecipientValidatorAction(new NullLogger(), $resolver))->execute($this->assertionContext('https://other-sp.example.com/acs'));
    }

    #[DataProvider('resolverProvider')]
    public function test_recipient_matching_an_endpoint_that_is_not_an_acs_is_rejected(EndpointResolverInterface $resolver): void
    {
        $this->expectException(LightSamlContextException::class);

        (new RecipientValidatorAction(new NullLogger(), $resolver))->execute($this->assertionContext(self::SLO));
    }

    #[DataProvider('resolverProvider')]
    public function test_response_destination_matching_own_acs_is_accepted(EndpointResolverInterface $resolver): void
    {
        (new DestinationValidatorResponseAction(new NullLogger(), $resolver))->execute($this->responseContext(self::ACS));
        $this->addToAssertionCount(1);
    }

    #[DataProvider('resolverProvider')]
    public function test_response_destination_of_another_service_provider_is_rejected(EndpointResolverInterface $resolver): void
    {
        $this->expectException(LightSamlContextException::class);
        $this->expectExceptionMessage('Invalid inbound message destination "https://other-sp.example.com/acs"');

        (new DestinationValidatorResponseAction(new NullLogger(), $resolver))->execute($this->responseContext('https://other-sp.example.com/acs'));
    }

    #[DataProvider('resolverProvider')]
    public function test_response_destination_is_compared_strictly(EndpointResolverInterface $resolver): void
    {
        $this->expectException(LightSamlContextException::class);

        (new DestinationValidatorResponseAction(new NullLogger(), $resolver))->execute($this->responseContext(self::ACS . '/'));
    }

    private function profileContext(): ProfileContext
    {
        $spSsoDescriptor = (new SpSsoDescriptor())
            ->addAssertionConsumerService((new AssertionConsumerService())->setBinding(SamlConstants::BINDING_SAML2_HTTP_POST)->setLocation(self::ACS))
            ->addSingleLogoutService((new SingleLogoutService())->setBinding(SamlConstants::BINDING_SAML2_HTTP_REDIRECT)->setLocation(self::SLO));

        $context = new ProfileContext(Profiles::SSO_SP_RECEIVE_RESPONSE, ProfileContext::ROLE_SP);
        $context->getOwnEntityContext()->setEntityDescriptor(
            (new EntityDescriptor('https://sp.example.com'))->addItem($spSsoDescriptor)
        );

        return $context;
    }

    private function assertionContext(string $recipient): AssertionContext
    {
        $assertion = (new Assertion())
            ->addItem(new AuthnStatement())
            ->setSubject(
                (new Subject())->addSubjectConfirmation(
                    (new SubjectConfirmation())
                        ->setMethod(SamlConstants::CONFIRMATION_METHOD_BEARER)
                        ->setSubjectConfirmationData((new SubjectConfirmationData())->setRecipient($recipient))
                )
            );

        $context = new AssertionContext();
        $context->setAssertion($assertion);
        $context->setParent($this->profileContext());

        return $context;
    }

    private function responseContext(string $destination): ProfileContext
    {
        $context = $this->profileContext();
        $context->getInboundContext()->setMessage((new Response())->setDestination($destination));

        return $context;
    }
}
