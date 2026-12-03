<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

use StarSearchMini\Requests\SearchRequest;

final class HybridSearchQuery implements SearchQueryInterface
{
    private const VECTOR_FIELD = 'embedding';
    private const PAGINATION_DEPTH = 1000;

    public function __construct(
        private readonly SearchRequest $request,
        private readonly array $vector,
        private readonly string $pipeline,
        private readonly float $minScore
    ) {
    }

    public function toArray(): array
    {
        $size = $this->request->offset() + $this->request->limit;

        return [
            'from' => 0,
            'size' => $size,
            'track_total_hits' => false,
            'search_pipeline' => $this->pipeline,
            'query' => [
                'hybrid' => [
                    'pagination_depth' => max(self::PAGINATION_DEPTH, $size),
                    'queries' => $this->subQueries(),
                ],
            ],
        ];
    }

    public function countQuery(): array
    {
        return [
            'size' => 0,
            'track_total_hits' => true,
            'query' => ['bool' => ['should' => $this->subQueries(), 'minimum_should_match' => 1]],
        ];
    }

    private function subQueries(): array
    {
        $term = $this->request->term;
        $builder = new FilterBuilder($this->request);
        $filters = array_merge($builder->base(), $builder->selected());

        return [
            $this->filtered($this->exact($term), $filters),
            $this->filtered(['prefix' => ['sku' => ['value' => $term]]], $filters),
            (new StorefrontSearchQuery($this->request))->query(),
            [
                'knn' => [
                    self::VECTOR_FIELD => [
                        'vector' => $this->vector,
                        'min_score' => $this->minScore,
                        'filter' => ['bool' => ['filter' => $filters]],
                    ],
                ],
            ],
        ];
    }

    private function exact(string $term): array
    {
        return [
            'bool' => [
                'should' => [
                    ['term' => ['sku' => ['value' => $term]]],
                    ['term' => ['name.exact' => ['value' => $term]]],
                ],
                'minimum_should_match' => 1,
            ],
        ];
    }

    private function filtered(array $query, array $filters): array
    {
        return ['bool' => ['must' => [$query], 'filter' => $filters]];
    }
}
