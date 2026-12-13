<?php

namespace Tests\Resolver\Endpoint;

use LightSaml\Criteria\CriteriaSet;
use LightSaml\Model\Metadata\AssertionConsumerService;
use LightSaml\Model\Metadata\EndpointReference;
use LightSaml\Model\Metadata\EntityDescriptor;
use LightSaml\Model\Metadata\IdpSsoDescriptor;
use LightSaml\Model\Metadata\SingleLogoutService;
use LightSaml\Model\Metadata\SingleSignOnService;
use LightSaml\Model\Metadata\SpSsoDescriptor;
use LightSaml\Resolver\Endpoint\BindingEndpointResolver;
use LightSaml\Resolver\Endpoint\CompositeEndpointResolver;
use LightSaml\Resolver\Endpoint\Criteria\BindingCriteria;
use LightSaml\Resolver\Endpoint\Criteria\DescriptorTypeCriteria;
use LightSaml\Resolver\Endpoint\Criteria\IndexCriteria;
use LightSaml\Resolver\Endpoint\Criteria\LocationCriteria;
use LightSaml\Resolver\Endpoint\Criteria\ServiceTypeCriteria;
use LightSaml\Resolver\Endpoint\DescriptorTypeEndpointResolver;
use LightSaml\Resolver\Endpoint\IndexEndpointResolver;
use LightSaml\Resolver\Endpoint\LocationEndpointResolver;
use LightSaml\Resolver\Endpoint\ServiceTypeEndpointResolver;
use LightSaml\SamlConstants;
use Tests\BaseTestCase;

class FilteringEndpointResolversTest extends BaseTestCase
{
    public function test_location_resolver_keeps_exact_location_only(): void
    {
        $result = (new LocationEndpointResolver())->resolve(
            new CriteriaSet([new LocationCriteria('https://sp.example.com/acs')]),
            $this->candidates()
        );

        $this->assertSame(['https://sp.example.com/acs'], $this->locations($result));
    }

    public function test_location_resolver_compares_strictly(): void
    {
        $result = (new LocationEndpointResolver())->resolve(
            new CriteriaSet([new LocationCriteria('https://sp.example.com/acs/')]),
            $this->candidates()
        );

        $this->assertSame([], $result);
    }

    public function test_descriptor_type_resolver(): void
    {
        $result = (new DescriptorTypeEndpointResolver())->resolve(
            new CriteriaSet([new DescriptorTypeCriteria(IdpSsoDescriptor::class)]),
            $this->candidates()
        );

        $this->assertSame(['https://idp.example.com/sso'], $this->locations($result));
    }

    public function test_service_type_resolver(): void
    {
        $result = (new ServiceTypeEndpointResolver())->resolve(
            new CriteriaSet([new ServiceTypeCriteria(SingleLogoutService::class)]),
            $this->candidates()
        );

        $this->assertSame(['https://sp.example.com/slo'], $this->locations($result));
    }

    public function test_index_resolver(): void
    {
        $result = (new IndexEndpointResolver())->resolve(new CriteriaSet([new IndexCriteria(2)]), $this->candidates());

        $this->assertSame(['https://sp.example.com/acs2'], $this->locations($result));
    }

    public function test_resolvers_return_all_candidates_without_their_criteria(): void
    {
        foreach ([new LocationEndpointResolver(), new DescriptorTypeEndpointResolver(), new ServiceTypeEndpointResolver(), new IndexEndpointResolver()] as $resolver) {
            $this->assertCount(5, $resolver->resolve(new CriteriaSet(), $this->candidates()));
        }
    }

    public function test_default_composite_resolver_applies_every_criteria(): void
    {
        $result = CompositeEndpointResolver::createDefault()->resolve(
            new CriteriaSet([
                new DescriptorTypeCriteria(SpSsoDescriptor::class),
                new ServiceTypeCriteria(AssertionConsumerService::class),
                new BindingCriteria([SamlConstants::BINDING_SAML2_HTTP_POST]),
            ]),
            $this->candidates()
        );

        $this->assertSame(['https://sp.example.com/acs'], $this->locations($result));
    }

    public function test_composite_resolver_applies_resolvers_in_sequence(): void
    {
        $resolver = (new CompositeEndpointResolver())
            ->add(new ServiceTypeEndpointResolver())
            ->add(new BindingEndpointResolver());

        $result = $resolver->resolve(
            new CriteriaSet([
                new ServiceTypeCriteria(AssertionConsumerService::class),
                new BindingCriteria([SamlConstants::BINDING_SAML2_HTTP_ARTIFACT, SamlConstants::BINDING_SAML2_HTTP_POST]),
            ]),
            $this->candidates()
        );

        $this->assertSame(['https://sp.example.com/acs2', 'https://sp.example.com/acs'], $this->locations($result));
    }

    /**
     * @return EndpointReference[]
     */
    private function candidates(): array
    {
        $sp = (new SpSsoDescriptor())
            ->addAssertionConsumerService((new AssertionConsumerService('https://sp.example.com/acs', SamlConstants::BINDING_SAML2_HTTP_POST))->setIndex(1))
            ->addAssertionConsumerService((new AssertionConsumerService('https://sp.example.com/acs2', SamlConstants::BINDING_SAML2_HTTP_ARTIFACT))->setIndex(2))
            ->addSingleLogoutService(new SingleLogoutService('https://sp.example.com/slo', SamlConstants::BINDING_SAML2_HTTP_REDIRECT));
        $idp = (new IdpSsoDescriptor())
            ->addSingleSignOnService(new SingleSignOnService('https://idp.example.com/sso', SamlConstants::BINDING_SAML2_HTTP_REDIRECT));
        $entity = (new EntityDescriptor('https://example.com'))->addItem($sp)->addItem($idp);

        $candidates = $entity->getAllEndpoints();
        $candidates[] = new EndpointReference($entity, $sp, new AssertionConsumerService('https://sp.example.com/no-index', SamlConstants::BINDING_SAML2_HTTP_REDIRECT));

        return $candidates;
    }

    /**
     * @param EndpointReference[] $references
     *
     * @return string[]
     */
    private function locations(array $references): array
    {
        return array_values(array_map(fn (EndpointReference $reference): ?string => $reference->getEndpoint()->getLocation(), $references));
    }
}
