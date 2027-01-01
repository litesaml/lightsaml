<?php

namespace LightSaml\Action\Assertion\Inbound;

use LightSaml\Action\Assertion\AbstractAssertionAction;
use LightSaml\Context\Profile\AssertionContext;
use LightSaml\Context\Profile\Helper\LogHelper;
use LightSaml\Context\Profile\ProfileContext;
use LightSaml\Error\LightSamlContextException;
use LightSaml\Model\Assertion\Issuer;
use LightSaml\Store\EntityDescriptor\EntityDescriptorStoreInterface;
use Psr\Log\LoggerInterface;

class KnownAssertionIssuerAction extends AbstractAssertionAction
{
    public function __construct(LoggerInterface $logger, private readonly EntityDescriptorStoreInterface $idpEntityDescriptorProvider)
    {
        parent::__construct($logger);
    }

    protected function doExecute(AssertionContext $context): void
    {
        if (!$context->getAssertion()->getIssuer() instanceof Issuer) {
            $message = 'Assertion element must have an issuer element';
            $this->logger->error($message, LogHelper::getActionErrorContext($context, $this));
            throw new LightSamlContextException($context, $message);
        }

        if (false == $this->idpEntityDescriptorProvider->has($context->getAssertion()->getIssuer()->getValue())) {
            $message = sprintf("Unknown issuer '%s'", $context->getAssertion()->getIssuer()->getValue());
            $this->logger->error($message, LogHelper::getActionErrorContext($context, $this, [
                'messageIssuer' => $context->getAssertion()->getIssuer()->getValue(),
            ]));
            throw new LightSamlContextException($context, $message);
        }

        $this->assertIssuedByResponseParty($context);

        $this->logger->debug(
            sprintf('Known assertion issuer: "%s"', $context->getAssertion()->getIssuer()->getValue()),
            LogHelper::getActionContext($context, $this)
        );
    }

    /**
     * The session is attributed to the party resolved from the Response issuer, which is not
     * authenticated when the Response is not signed (GHSA-gqhq-rqf9-wj67).
     */
    private function assertIssuedByResponseParty(AssertionContext $context): void
    {
        $profileContext = $context->getParent();
        if (!$profileContext instanceof ProfileContext) {
            return;
        }

        $partyContext = $profileContext->getPartyEntityContext();
        $partyEntityId = $partyContext->getEntityDescriptor()?->getEntityID() ?? $partyContext->getEntityId();
        $issuer = $context->getAssertion()->getIssuer()->getValue();
        if (null === $partyEntityId || $partyEntityId === $issuer) {
            return;
        }

        $message = sprintf("Assertion issuer '%s' does not match response party '%s'", $issuer, $partyEntityId);
        $this->logger->error($message, LogHelper::getActionErrorContext($context, $this, [
            'assertionIssuer' => $issuer,
            'partyEntityId' => $partyEntityId,
        ]));
        throw new LightSamlContextException($context, $message);
    }
}
