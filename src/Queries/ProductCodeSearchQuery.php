<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

use StarSearchMini\Requests\SearchRequest;

final class ProductCodeSearchQuery implements SearchQueryInterface
{
    public function __construct(private readonly SearchRequest $request)
    {
    }

    public function toArray(): array
    {
        return [
            'from' => 0,
            'size' => $this->request->offset() + $this->request->limit,
            'track_total_hits' => false,
            'query' => $this->query(),
            'sort' => $this->sort(),
        ];
    }

    public function countQuery(): array
    {
        return [
            'size' => 0,
            'track_total_hits' => true,
            'query' => $this->query(),
        ];
    }

    private function query(): array
    {
        $filters = new FilterBuilder($this->request);

        return [
            'bool' => [
                'filter' => array_merge(
                    $filters->base(),
                    $filters->selected(),
                    [$this->codeFilter($this->request->term)]
                ),
            ],
        ];
    }

    private function codeFilter(string $term): array
    {
        $term = strtolower($term);

        return [
            'bool' => [
                'should' => [
                    ['prefix' => ['sku' => ['value' => $term]]],
                    [
                        'nested' => [
                            'path' => 'variants',
                            'query' => [
                                'prefix' => [
                                    'variants.sku' => ['value' => $term],
                                ],
                            ],
                        ],
                    ],
                ],
                'minimum_should_match' => 1,
            ],
        ];
    }

    private function sort(): array
    {
        return [['total_sold' => 'desc'], ['product_id' => 'asc']];
    }
}
