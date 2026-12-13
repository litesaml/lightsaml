<?php

namespace LightSaml\Resolver\Endpoint;

use LightSaml\Criteria\CriteriaSet;
use LightSaml\Model\Metadata\EndpointReference;

/**
 * Applies several endpoint resolvers in sequence, each one filtering the result of the previous.
 */
class CompositeEndpointResolver implements EndpointResolverInterface
{
    /**
     * @param EndpointResolverInterface[] $resolvers
     */
    public function __construct(protected array $resolvers = [])
    {
    }

    public function add(EndpointResolverInterface $resolver): static
    {
        $this->resolvers[] = $resolver;

        return $this;
    }

    /**
     * The resolvers that filter on every criteria lightsaml uses: descriptor type, service type,
     * location, index, and binding (which also orders the result by binding preference).
     */
    public static function createDefault(): self
    {
        return new self([
            new DescriptorTypeEndpointResolver(),
            new ServiceTypeEndpointResolver(),
            new LocationEndpointResolver(),
            new IndexEndpointResolver(),
            new BindingEndpointResolver(),
        ]);
    }

    /**
     * @param EndpointReference[] $candidates
     *
     * @return EndpointReference[]
     */
    public function resolve(CriteriaSet $criteriaSet, array $candidates): array
    {
        $result = $candidates;
        foreach ($this->resolvers as $resolver) {
            $result = $resolver->resolve($criteriaSet, $result);
        }

        return $result;
    }
}
