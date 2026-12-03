<?php

declare(strict_types=1);

namespace StarSearchMini\Search;

use StarSearchMini\Embeddings\EmbeddingClient;
use StarSearchMini\Queries\HybridSearchQuery;
use StarSearchMini\Queries\TextMatch;
use StarSearchMini\Requests\SearchRequest;

final class SemanticSearch
{
    public function __construct(
        private readonly EmbeddingClient $embeddings,
        private readonly string $pipeline,
        private readonly float $minScore
    ) {
    }

    public function queryFor(SearchRequest $request): ?HybridSearchQuery
    {
        if ($request->term === '' || $request->sort !== 'relevance' || TextMatch::productCodeQuery($request->term) !== null) {
            return null;
        }

        $vector = $this->embeddings->embed($request->term);
        if ($vector === null) {
            return null;
        }

        return new HybridSearchQuery($request, $vector, $this->pipeline, $this->minScore);
    }
}
