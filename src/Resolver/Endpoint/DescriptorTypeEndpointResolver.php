<?php

namespace LightSaml\Resolver\Endpoint;

use LightSaml\Criteria\CriteriaSet;
use LightSaml\Model\Metadata\EndpointReference;
use LightSaml\Resolver\Endpoint\Criteria\DescriptorTypeCriteria;

class DescriptorTypeEndpointResolver implements EndpointResolverInterface
{
    /**
     * @param EndpointReference[] $candidates
     *
     * @return EndpointReference[]
     */
    public function resolve(CriteriaSet $criteriaSet, array $candidates): array
    {
        if (false === $criteriaSet->has(DescriptorTypeCriteria::class)) {
            return $candidates;
        }

        $result = [];
        /** @var DescriptorTypeCriteria $criteria */
        foreach ($criteriaSet->get(DescriptorTypeCriteria::class) as $criteria) {
            foreach ($candidates as $endpointReference) {
                if (is_a($endpointReference->getDescriptor(), $criteria->getDescriptorType())) {
                    $result[] = $endpointReference;
                }
            }
        }

        return $result;
    }
}
