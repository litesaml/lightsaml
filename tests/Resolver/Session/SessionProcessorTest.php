<?php

namespace Tests\Resolver\Session;

use DateTime;
use LightSaml\Model\Assertion\Assertion;
use LightSaml\Model\Assertion\AuthnStatement;
use LightSaml\Model\Assertion\NameID;
use LightSaml\Model\Assertion\Subject;
use LightSaml\Model\Assertion\SubjectConfirmation;
use LightSaml\Provider\TimeProvider\TimeProviderInterface;
use LightSaml\Resolver\Session\SessionProcessor;
use LightSaml\SamlConstants;
use LightSaml\State\Sso\SsoSessionState;
use LightSaml\Store\Sso\SsoStateFixedStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\BaseTestCase;

class SessionProcessorTest extends BaseTestCase
{
    /** @return array<string, array{?string, ?string}> */
    public static function optional_values_provider(): array
    {
        return [
            'all values' => [SamlConstants::NAME_ID_FORMAT_EMAIL, 'session-index'],
            'no SessionIndex' => [SamlConstants::NAME_ID_FORMAT_EMAIL, null],
            'no NameID Format' => [null, 'session-index'],
            'no SessionIndex and no NameID Format' => [null, null],
        ];
    }

    #[DataProvider('optional_values_provider')]
    public function test_creates_then_reuses_session(?string $nameIdFormat, ?string $sessionIndex): void
    {
        $store = new SsoStateFixedStore();
        $processor = new SessionProcessor($store, $this->timeProvider());

        $processor->processAssertions([$this->assertion($nameIdFormat, $sessionIndex)], 'https://sp.com', 'https://idp.com');
        $processor->processAssertions([$this->assertion($nameIdFormat, $sessionIndex)], 'https://sp.com', 'https://idp.com');

        $sessions = $store->get()->getSsoSessions();
        $this->assertCount(1, $sessions);
        $this->assertInstanceOf(SsoSessionState::class, $sessions[0]);
        $this->assertSame('user@idp.com', $sessions[0]->getNameId());
        $this->assertSame($nameIdFormat ?? '', $sessions[0]->getNameIdFormat());
        $this->assertSame($sessionIndex ?? '', $sessions[0]->getSessionIndex());
    }

    private function assertion(?string $nameIdFormat, ?string $sessionIndex): Assertion
    {
        $nameId = new NameID('user@idp.com');
        if (null !== $nameIdFormat) {
            $nameId->setFormat($nameIdFormat);
        }

        $statement = (new AuthnStatement())->setAuthnInstant(new DateTime('2027-01-01T10:00:00Z'));
        if (null !== $sessionIndex) {
            $statement->setSessionIndex($sessionIndex);
        }

        $subject = (new Subject())
            ->setNameID($nameId)
            ->addSubjectConfirmation((new SubjectConfirmation())->setMethod(SamlConstants::CONFIRMATION_METHOD_BEARER));

        return (new Assertion())->setSubject($subject)->addItem($statement);
    }

    private function timeProvider(): TimeProviderInterface
    {
        return new class () implements TimeProviderInterface {
            public function getTimestamp(): int
            {
                return $this->getDateTime()->getTimestamp();
            }

            public function getDateTime(): DateTime
            {
                return new DateTime('2027-01-01T10:00:00Z');
            }
        };
    }
}
