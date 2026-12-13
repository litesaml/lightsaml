<?php

namespace LightSaml\Action\Assertion\Inbound;

use LightSaml\Action\Assertion\AbstractAssertionAction;
use LightSaml\Context\Profile\AssertionContext;
use LightSaml\Context\Profile\Helper\LogHelper;
use LightSaml\Error\LightSamlContextException;
use LightSaml\Model\Assertion\Conditions;

/**
 * Rejects an assertion whose AudienceRestriction does not include the own entity ID
 * (SAML Core 2.5.1.4): an assertion issued for another service provider must not be
 * accepted here.
 *
 * Every AudienceRestriction must include the own entity ID. An assertion without any
 * AudienceRestriction is accepted.
 */
class AudienceValidatorAction extends AbstractAssertionAction
{
    protected function doExecute(AssertionContext $context): void
    {
        $conditions = $context->getAssertion()->getConditions();
        if (!$conditions instanceof Conditions || [] === $conditions->getAllAudienceRestrictions()) {
            $this->logger->debug('Assertion has no AudienceRestriction', LogHelper::getActionContext($context, $this));

            return;
        }

        $ownEntityId = $context->getProfileContext()->getOwnEntityDescriptor()->getEntityID();

        foreach ($conditions->getAllAudienceRestrictions() as $audienceRestriction) {
            $audiences = $audienceRestriction->getAllAudience();
            if (false === in_array($ownEntityId, $audiences, true)) {
                $message = sprintf("Assertion AudienceRestriction does not include own entity ID '%s'", $ownEntityId);
                $this->logger->error($message, LogHelper::getActionErrorContext($context, $this, [
                    'ownEntityId' => $ownEntityId,
                    'audiences' => $audiences,
                ]));
                throw new LightSamlContextException($context, $message);
            }
        }

        $this->logger->debug(
            sprintf('Assertion audience includes own entity ID "%s"', $ownEntityId),
            LogHelper::getActionContext($context, $this)
        );
    }
}
