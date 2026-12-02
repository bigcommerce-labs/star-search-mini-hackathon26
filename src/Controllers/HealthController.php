<?php

declare(strict_types=1);

namespace StarSearchMini\Controllers;

use StarSearchMini\Http\Response;
use StarSearchMini\Search\OpenSearchClient;
use StarSearchMini\Search\SearchException;

final class HealthController
{
    public function __construct(
        private readonly OpenSearchClient $client,
        private readonly string $index
    ) {
    }

    public function check(): Response
    {
        try {
            $health = $this->client->clusterHealth();
        } catch (SearchException $e) {
            return new Response(503, ['status' => 'down', 'search' => $e->getMessage()]);
        }

        try {
            $products = $this->client->count($this->index);
        } catch (SearchException) {
            $products = null;
        }

        return Response::ok([
            'status' => 'ok',
            'search' => $health['status'] ?? 'unknown',
            'index' => $this->index,
            'products' => $products,
        ]);
    }
}
