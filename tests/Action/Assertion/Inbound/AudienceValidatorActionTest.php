<?php

namespace Tests\Action\Assertion\Inbound;

use LightSaml\Action\Assertion\Inbound\AudienceValidatorAction;
use LightSaml\Build\Container\BuildContainerInterface;
use LightSaml\Builder\Action\Profile\SingleSignOn\Sp\SsoSpValidateAssertionActionBuilder;
use LightSaml\Context\Profile\AssertionContext;
use LightSaml\Context\Profile\ProfileContext;
use LightSaml\Error\LightSamlContextException;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\AudienceRestriction;
use LightSaml\Model\Assertion\Conditions;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Profile\Profiles;
use Psr\Log\NullLogger;
use Tests\BaseTestCase;

/**
 * GHSA-2wxf-v443-pf8r: an assertion issued for another service provider must be rejected.
 */
class AudienceValidatorActionTest extends BaseTestCase
{
    private const OWN_ENTITY_ID = 'https://sp-a.example.com';

    public function test_accepts_assertion_without_conditions(): void
    {
        $this->execute(new Assertion());
        $this->addToAssertionCount(1);
    }

    public function test_accepts_assertion_without_audience_restriction(): void
    {
        $this->execute((new Assertion())->setConditions(new Conditions()));
        $this->addToAssertionCount(1);
    }

    public function test_accepts_audience_restriction_including_own_entity_id(): void
    {
        $this->execute($this->assertionWithAudiences(['https://sp-b.example.com', self::OWN_ENTITY_ID]));
        $this->addToAssertionCount(1);
    }

    public function test_rejects_assertion_issued_for_another_service_provider(): void
    {
        $this->expectException(LightSamlContextException::class);
        $this->expectExceptionMessage("Assertion AudienceRestriction does not include own entity ID 'https://sp-a.example.com'");

        $this->execute($this->assertionWithAudiences(['https://sp-b.example.com']));
    }

    public function test_rejects_when_one_of_several_audience_restrictions_excludes_own_entity_id(): void
    {
        $conditions = (new Conditions())
            ->addItem(new AudienceRestriction([self::OWN_ENTITY_ID]))
            ->addItem(new AudienceRestriction(['https://sp-b.example.com']));

        $this->expectException(LightSamlContextException::class);

        $this->execute((new Assertion())->setConditions($conditions));
    }

    public function test_compares_audience_strictly(): void
    {
        $this->expectException(LightSamlContextException::class);

        // '1e3' == '1000' in PHP: a loose comparison would accept it.
        $this->execute($this->assertionWithAudiences(['1e3']), '1000');
    }

    public function test_sp_assertion_pipeline_validates_audience(): void
    {
        $buildContainer = $this->createStub(BuildContainerInterface::class);
        $classes = array_map('get_class', (new SsoSpValidateAssertionActionBuilder($buildContainer))->build()->getChildren());

        $this->assertContains(AudienceValidatorAction::class, $classes);
    }

    /**
     * @param string[] $audiences
     */
    private function assertionWithAudiences(array $audiences): Assertion
    {
        return (new Assertion())->setConditions((new Conditions())->addItem(new AudienceRestriction($audiences)));
    }

    private function execute(Assertion $assertion, string $ownEntityId = self::OWN_ENTITY_ID): void
    {
        $profileContext = new ProfileContext(Profiles::SSO_SP_RECEIVE_RESPONSE, ProfileContext::ROLE_SP);
        $profileContext->getOwnEntityContext()->setEntityDescriptor(new EntityDescriptor($ownEntityId));

        $context = new AssertionContext();
        $context->setAssertion($assertion);
        $context->setParent($profileContext);

        (new AudienceValidatorAction(new NullLogger()))->execute($context);
    }
}
