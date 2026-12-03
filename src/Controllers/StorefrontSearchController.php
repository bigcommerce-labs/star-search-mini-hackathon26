<?php

declare(strict_types=1);

namespace StarSearchMini\Controllers;

use StarSearchMini\Queries\ProductCodeSearchQuery;
use StarSearchMini\Queries\StorefrontSearchQuery;
use StarSearchMini\Requests\SearchRequest;
use StarSearchMini\ResponseParsers\StorefrontSearchParser;
use StarSearchMini\Search\OpenSearchClient;
use StarSearchMini\Search\SemanticSearch;
use StarSearchMini\Search\TermClassifier;

final class StorefrontSearchController extends SearchController
{
    public function __construct(
        OpenSearchClient $client,
        string $index,
        private readonly ?SemanticSearch $semantic = null
    ) {
        parent::__construct($client, $index);
    }

    protected function execute(SearchRequest $request): array
    {
        $query = TermClassifier::isProductCode($request->term)
            ? new ProductCodeSearchQuery($request)
            : ($this->semantic?->queryFor($request) ?? new StorefrontSearchQuery($request));

        $count = $this->client->search($this->index, $query->countQuery());
        $response = $this->client->search($this->index, $query->toArray());

        return (new StorefrontSearchParser())->parse($response, $count, $request);
    }
}
