<?php

declare(strict_types=1);

namespace StarSearchMini\Controllers;

use StarSearchMini\Http\Response;
use StarSearchMini\Requests\SearchRequest;
use StarSearchMini\Search\OpenSearchClient;

abstract class SearchController
{
    public function __construct(
        protected readonly OpenSearchClient $client,
        protected readonly string $index
    ) {
    }

    public function search(SearchRequest $request): Response
    {
        $started = hrtime(true);
        $body = $this->execute($request);
        $queries = $this->client->executedQueries();

        $body['took_ms'] = round((hrtime(true) - $started) / 1e6, 2);
        $body['search_took_ms'] = array_sum(array_column($queries, 'took_ms'));
        $body['search_calls'] = count($queries);

        if ($request->debug) {
            $body['debug'] = ['queries' => $queries];
        }

        return Response::ok($body);
    }

    abstract protected function execute(SearchRequest $request): array;
}
