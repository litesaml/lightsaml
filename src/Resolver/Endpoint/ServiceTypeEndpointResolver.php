<?php

namespace LightSaml\Resolver\Endpoint;

use LightSaml\Criteria\CriteriaSet;
use LightSaml\Model\Metadata\EndpointReference;
use LightSaml\Resolver\Endpoint\Criteria\ServiceTypeCriteria;

class ServiceTypeEndpointResolver implements EndpointResolverInterface
{
    /**
     * @param EndpointReference[] $candidates
     *
     * @return EndpointReference[]
     */
    public function resolve(CriteriaSet $criteriaSet, array $candidates): array
    {
        if (false === $criteriaSet->has(ServiceTypeCriteria::class)) {
            return $candidates;
        }

        $result = [];
        /** @var ServiceTypeCriteria $criteria */
        foreach ($criteriaSet->get(ServiceTypeCriteria::class) as $criteria) {
            foreach ($candidates as $endpointReference) {
                if (is_a($endpointReference->getEndpoint(), $criteria->getServiceType())) {
                    $result[] = $endpointReference;
                }
            }
        }

        return $result;
    }
}
