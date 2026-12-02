<?php

declare(strict_types=1);

namespace StarSearchMini\Controllers;

use StarSearchMini\Facets\FacetConfig;
use StarSearchMini\Queries\StorefrontFacetsQuery;
use StarSearchMini\Requests\SearchRequest;
use StarSearchMini\ResponseParsers\StorefrontFacetsParser;
use StarSearchMini\Search\OpenSearchClient;

final class StorefrontFacetsController extends SearchController
{
    public function __construct(
        OpenSearchClient $client,
        string $index,
        private readonly FacetConfig $facets
    ) {
        parent::__construct($client, $index);
    }

    protected function execute(SearchRequest $request): array
    {
        $query = new StorefrontFacetsQuery($request, $this->facets);
        $aggregations = [];

        foreach ($query->facets() as $facet) {
            $response = $this->client->search($this->index, $query->forFacet($facet));
            $aggregations[$facet] = $response['aggregations'][$facet] ?? [];
        }

        return (new StorefrontFacetsParser($this->facets))->parse(['aggregations' => $aggregations], $request);
    }
}
