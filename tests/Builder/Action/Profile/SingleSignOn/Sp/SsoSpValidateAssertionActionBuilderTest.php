<?php

namespace Tests\Builder\Action\Profile\SingleSignOn\Sp;

use DateTime;
use LightSaml\Action\Assertion\Inbound\AssertionSignatureValidatorAction;
use LightSaml\Action\Assertion\Inbound\RepeatedIdValidatorAction;
use LightSaml\Action\CompositeAction;
use LightSaml\Build\Container\BuildContainerInterface;
use LightSaml\Build\Container\PartyContainerInterface;
use LightSaml\Build\Container\ServiceContainerInterface;
use LightSaml\Build\Container\StoreContainerInterface;
use LightSaml\Build\Container\SystemContainerInterface;
use LightSaml\Builder\Action\Profile\SingleSignOn\Sp\SsoSpValidateAssertionActionBuilder;
use LightSaml\Context\Profile\AssertionContext;
use LightSaml\Context\Profile\ProfileContext;
use LightSaml\Criteria\CriteriaSet;
use LightSaml\Error\LightSamlContextException;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\AuthnStatement;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Assertion\SubjectConfirmation;
use LightSaml\Model\Assertion\SubjectConfirmationData;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Profile\Profiles;
use LightSaml\Provider\TimeProvider\TimeProviderInterface;
use LightSaml\Resolver\Endpoint\EndpointResolverInterface;
use LightSaml\SamlConstants;
use LightSaml\Store\EntityDescriptor\EntityDescriptorStoreInterface;
use LightSaml\Store\Id\IdArrayStore;
use LightSaml\Store\Request\RequestStateStoreInterface;
use LightSaml\Validator\Model\Assertion\AssertionTimeValidator;
use LightSaml\Validator\Model\Assertion\AssertionValidatorInterface;
use LightSaml\Validator\Model\Signature\SignatureValidatorInterface;
use Psr\Log\NullLogger;
use Tests\BaseTestCase;

class SsoSpValidateAssertionActionBuilderTest extends BaseTestCase
{
    public function test_signature_is_verified_before_assertion_id_is_stored(): void
    {
        $classes = array_map('get_class', $this->buildAction(new IdArrayStore())->getChildren());

        $signature = array_search(AssertionSignatureValidatorAction::class, $classes, true);
        $repeatedId = array_search(RepeatedIdValidatorAction::class, $classes, true);

        $this->assertIsInt($signature);
        $this->assertIsInt($repeatedId);
        $this->assertLessThan($repeatedId, $signature);
        $this->assertSame(RepeatedIdValidatorAction::class, end($classes), 'The ID store must be written by the last action');
    }

    public function test_unsigned_assertion_is_not_stored_in_id_store(): void
    {
        $idStore = new IdArrayStore();
        $context = new AssertionContext();
        $context->setAssertion($this->unsignedBearerAssertion());
        $profileContext = new ProfileContext(Profiles::SSO_SP_RECEIVE_RESPONSE, ProfileContext::ROLE_SP);
        $profileContext->getOwnEntityContext()->setEntityDescriptor(new EntityDescriptor('https://sp.example.com'));
        $context->setParent($profileContext);
        $this->assertTrue($context->getAssertion()->hasBearerSubject());

        try {
            $this->buildAction($idStore)->execute($context);
            $this->fail('An unsigned assertion must be rejected');
        } catch (LightSamlContextException $e) {
            $this->assertSame('Assertions must be signed', $e->getMessage());
        }

        $this->assertFalse($idStore->has('https://idp.example.com', '_attacker_controlled_id'));
    }

    private function buildAction(IdArrayStore $idStore): CompositeAction
    {
        $system = $this->createStub(SystemContainerInterface::class);
        $system->method('getLogger')->willReturn(new NullLogger());
        $timeProvider = $this->createStub(TimeProviderInterface::class);
        $timeProvider->method('getTimestamp')->willReturn(time());
        $system->method('getTimeProvider')->willReturn($timeProvider);

        $service = $this->createStub(ServiceContainerInterface::class);
        $service->method('getAssertionValidator')->willReturn($this->createStub(AssertionValidatorInterface::class));
        $service->method('getAssertionTimeValidator')->willReturn($this->createStub(AssertionTimeValidator::class));
        $endpointResolver = $this->createStub(EndpointResolverInterface::class);
        $endpointResolver->method('resolve')->willReturnCallback(fn (CriteriaSet $criteriaSet): array => [$this->getEndpointReferenceMatching($criteriaSet)]);
        $service->method('getEndpointResolver')->willReturn($endpointResolver);
        $service->method('getSignatureValidator')->willReturn($this->createStub(SignatureValidatorInterface::class));

        $store = $this->createStub(StoreContainerInterface::class);
        $store->method('getIdStateStore')->willReturn($idStore);
        $store->method('getRequestStateStore')->willReturn($this->createStub(RequestStateStoreInterface::class));

        $idpStore = $this->createStub(EntityDescriptorStoreInterface::class);
        $idpStore->method('has')->willReturn(true);
        $party = $this->createStub(PartyContainerInterface::class);
        $party->method('getIdpEntityDescriptorStore')->willReturn($idpStore);

        $buildContainer = $this->createStub(BuildContainerInterface::class);
        $buildContainer->method('getSystemContainer')->willReturn($system);
        $buildContainer->method('getServiceContainer')->willReturn($service);
        $buildContainer->method('getStoreContainer')->willReturn($store);
        $buildContainer->method('getPartyContainer')->willReturn($party);

        return (new SsoSpValidateAssertionActionBuilder($buildContainer))->build();
    }

    private function unsignedBearerAssertion(): Assertion
    {
        return (new Assertion())
            ->setId('_attacker_controlled_id')
            ->setIssuer(new Issuer('https://idp.example.com'))
            ->addItem(new AuthnStatement())
            ->setSubject(
                (new Subject())
                    ->setNameID(new NameID('attacker'))
                    ->addSubjectConfirmation(
                        (new SubjectConfirmation())
                            ->setMethod(SamlConstants::CONFIRMATION_METHOD_BEARER)
                            ->setSubjectConfirmationData(
                                (new SubjectConfirmationData())
                                    ->setRecipient('https://sp.example.com/acs')
                                    ->setNotOnOrAfter(new DateTime('9999-12-31T00:00:00Z'))
                            )
                    )
            );
    }
}
