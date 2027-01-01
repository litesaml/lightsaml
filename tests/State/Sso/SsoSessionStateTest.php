<?php

namespace Tests\State\Sso;

use DateTime;
use LightSaml\Meta\ParameterBag;
use LightSaml\State\Sso\SsoSessionState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\BaseTestCase;

class SsoSessionStateTest extends BaseTestCase
{
    public function test_constructs_without_arguments(): void
    {
        new SsoSessionState();
        $this->assertTrue(true);
    }

    /** @return array<array{string}> */
    public static function property_getter_setter_provider(): array
    {
        return [
            ['IdpEntityId'],
            ['SpEntityId'],
            ['NameId'],
            ['NameIdFormat'],
            ['SessionIndex'],
            ['FirstAuthOn', new DateTime('2015-10-27 08:00:00')],
            ['LastAuthOn', new DateTime('2015-10-27 10:00:00')],
            ['SessionInstant', new DateTime('2015-10-27 06:00:00')],
        ];
    }

    #[DataProvider('property_getter_setter_provider')]
    public function test_property_getter_setter(string $property, string|DateTime $value = 'some.value'): void
    {
        $state = new SsoSessionState();
        $setter = sprintf('set%s', $property);
        $getter = sprintf('get%s', $property);
        $state->{$setter}($value);
        $this->assertEquals($value, $state->{$getter}());
    }

    public function test_serialization_and_deserialization(): void
    {
        $state = new SsoSessionState();
        $state
            ->setIdpEntityId($idp = 'IDP')
            ->setSpEntityId($sp = 'SP')
            ->setNameId($nameId = 'name.id')
            ->setNameIdFormat($nameIdFormat = 'name.id.format')
            ->setSessionIndex($sessionIndex = 'session.index')
            ->setFirstAuthOn($firstAuthOn = new DateTime('2015-10-27 08:00:00'))
            ->setLastAuthOn($lastAuthOn = new DateTime('2015-10-27 10:00:00'))
            ->setSessionInstant($sessionInstant = new DateTime('2015-10-27 06:00:00'))
        ;
        $data = serialize($state);

        $otherState = unserialize($data);

        $this->assertEquals($state->getIdpEntityId(), $otherState->getIdpEntityId());
        $this->assertEquals($state->getSpEntityId(), $otherState->getSpEntityId());
        $this->assertEquals($state->getNameId(), $otherState->getNameId());
        $this->assertEquals($state->getNameIdFormat(), $otherState->getNameIdFormat());
        $this->assertEquals($state->getSessionIndex(), $otherState->getSessionIndex());
        $this->assertEquals($state->getFirstAuthOn(), $otherState->getFirstAuthOn());
        $this->assertEquals($state->getLastAuthOn(), $otherState->getLastAuthOn());
        $this->assertEquals($state->getSessionInstant(), $otherState->getSessionInstant());
    }

    #[Group('deprecated')]
    public function test_add_option(): void
    {
        $state = new SsoSessionState();

        $values = [
            'a' => 1,
            'bbb' => 'bbbbbbb',
            'ccccccccccc' => new DateTime('2015-10-22 12:13:14')
        ];
        foreach ($values as $k => $v) {
            $state->addOption($k, $v);
        }

        $this->assertEquals($values, $state->getOptions());
    }

    #[Group('deprecated')]
    public function test_remove_option(): void
    {
        $state = new SsoSessionState();

        $state->addOption('aaa', 123);
        $state->addOption('b', 'bbbbb');
        $this->assertEquals(['aaa' => 123, 'b' => 'bbbbb'], $state->getOptions());

        $state->removeOption('aaa');
        $this->assertEquals(['b' => 'bbbbb'], $state->getOptions());
    }

    #[Group('deprecated')]
    public function test_has_option(): void
    {
        $state = new SsoSessionState();
        $this->assertFalse($state->hasOption('a'));

        $state->addOption('a', 123);
        $this->assertTrue($state->hasOption('a'));
    }

    public function test_has_parameters(): void
    {
        $state = new SsoSessionState();
        $this->assertInstanceOf(ParameterBag::class, $state->getParameters());
    }

    public function test_serialization(): void
    {
        $state = new SsoSessionState();
        $state->setIdpEntityId('idp');
        $state->setSpEntityId('sp');
        $state->setNameId('name-id');
        $state->setNameIdFormat('name-id-format');
        $state->setSessionIndex('session-index');
        $state->getParameters()->replace(['a' => 'abc', 'b' => 22, 'c' => [1, 2]]);

        /** @var SsoSessionState $other */
        $other = unserialize(serialize($state));

        $this->assertInstanceOf(SsoSessionState::class, $other);
        $this->assertInstanceOf(ParameterBag::class, $other->getParameters());

        $this->assertEquals($state->getIdpEntityId(), $other->getIdpEntityId());
        $this->assertEquals($state->getSpEntityId(), $other->getSpEntityId());
        $this->assertEquals($state->getNameId(), $other->getNameId());
        $this->assertEquals($state->getNameIdFormat(), $other->getNameIdFormat());
        $this->assertEquals($state->getSessionIndex(), $other->getSessionIndex());
        $this->assertEquals($state->getParameters()->all(), $other->getParameters()->all());
    }

    public function test_unserializes_state_stored_with_missing_values(): void
    {
        // Same data as stored by 4.x for a session without NameID Format and SessionIndex
        $state = new SsoSessionState();
        $state->__unserialize(['idp', 'sp', 'name-id', null, null, null, null, null, [], new ParameterBag()]);

        $this->assertSame('name-id', $state->getNameId());
        $this->assertSame('', $state->getNameIdFormat());
        $this->assertSame('', $state->getSessionIndex());
    }
}
