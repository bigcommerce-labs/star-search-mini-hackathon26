<?php

declare(strict_types=1);

namespace StarSearchMini\Controllers;

use StarSearchMini\Queries\StorefrontSearchQuery;
use StarSearchMini\Requests\SearchRequest;
use StarSearchMini\ResponseParsers\StorefrontSearchParser;

final class StorefrontSearchController extends SearchController
{
    protected function execute(SearchRequest $request): array
    {
        $query = new StorefrontSearchQuery($request);
        $count = $this->client->search($this->index, $query->countQuery());
        $response = $this->client->search($this->index, $query->toArray());

        return (new StorefrontSearchParser())->parse($response, $count, $request);
    }
}
