<?php

namespace LightSaml\Resolver\Endpoint;

use LightSaml\Criteria\CriteriaSet;
use LightSaml\Model\Metadata\EndpointReference;
use LightSaml\Model\Metadata\IndexedEndpoint;
use LightSaml\Resolver\Endpoint\Criteria\IndexCriteria;

class IndexEndpointResolver implements EndpointResolverInterface
{
    /**
     * @param EndpointReference[] $candidates
     *
     * @return EndpointReference[]
     */
    public function resolve(CriteriaSet $criteriaSet, array $candidates): array
    {
        if (false === $criteriaSet->has(IndexCriteria::class)) {
            return $candidates;
        }

        $result = [];
        /** @var IndexCriteria $criteria */
        foreach ($criteriaSet->get(IndexCriteria::class) as $criteria) {
            foreach ($candidates as $endpointReference) {
                if ($this->hasIndex($endpointReference, $criteria)) {
                    $result[] = $endpointReference;
                }
            }
        }

        return $result;
    }

    private function hasIndex(EndpointReference $endpointReference, IndexCriteria $criteria): bool
    {
        $endpoint = $endpointReference->getEndpoint();

        return $endpoint instanceof IndexedEndpoint
            && null !== $endpoint->getIndex()
            && (string) $endpoint->getIndex() === (string) $criteria->getIndex();
    }
}
