<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

use StarSearchMini\Facets\FacetConfig;
use StarSearchMini\Requests\SearchRequest;

final class StorefrontFacetsQuery implements QueryInterface
{
    public const TERM_FACET_SIZES = [
        'brand' => 25,
        'category' => 30,
    ];

    public const PRICE_RANGES = [
        ['key' => 'under_25', 'to' => 25],
        ['key' => '25_to_50', 'from' => 25, 'to' => 50],
        ['key' => '50_to_100', 'from' => 50, 'to' => 100],
        ['key' => '100_to_200', 'from' => 100, 'to' => 200],
        ['key' => '200_and_up', 'from' => 200],
    ];

    public const RATING_RANGES = [
        ['key' => '4_and_up', 'from' => 4],
        ['key' => '3_and_up', 'from' => 3],
        ['key' => '2_and_up', 'from' => 2],
        ['key' => '1_and_up', 'from' => 1],
    ];

    public function __construct(
        private readonly SearchRequest $request,
        private readonly FacetConfig $config
    ) {
    }

    public static function optionAggName(int $position): string
    {
        return 'option_' . $position;
    }

    public static function customFieldAggName(int $position): string
    {
        return 'custom_field_' . $position;
    }

    public function toArray(): array
    {
        return $this->body($this->aggregations());
    }

    public function facets(): array
    {
        return array_keys($this->aggregations());
    }

    public function forFacet(string $facet): array
    {
        return $this->body([$facet => $this->aggregations()[$facet]]);
    }

    private function body(array $aggs): array
    {
        $bool = ['filter' => (new FilterBuilder($this->request))->base()];

        if ($this->request->term !== '') {
            $bool['must'] = [TextMatch::matching($this->request->term)];
        }

        return [
            'size' => 0,
            'track_total_hits' => false,
            'query' => ['bool' => $bool],
            'aggs' => $aggs,
        ];
    }

    private function aggregations(): array
    {
        $filters = new FilterBuilder($this->request);
        $aggs = ['all' => $this->scoped($filters->selected(), null)];

        foreach (self::TERM_FACET_SIZES as $name => $size) {
            $aggs[$name] = $this->scoped($filters->selected($name), [
                'values' => ['terms' => ['field' => FilterBuilder::FIELDS[$name], 'size' => $size]],
            ]);
        }

        $aggs['price'] = $this->scoped($filters->selected('price'), [
            'values' => ['range' => ['field' => 'price', 'keyed' => false, 'ranges' => self::PRICE_RANGES]],
        ]);
        $aggs['rating'] = $this->scoped($filters->selected('rating'), [
            'values' => ['range' => ['field' => 'rating', 'keyed' => false, 'ranges' => self::RATING_RANGES]],
        ]);

        foreach ($this->config->variantOptions as $position => $name) {
            $aggs[self::optionAggName($position)] = $this->scoped(
                $filters->selected(FilterBuilder::optionKey($name)),
                ['variants' => $this->variantOptionAggregation($name)]
            );
        }

        foreach ($this->config->customFields as $position => $name) {
            $aggs[self::customFieldAggName($position)] = $this->scoped(
                $filters->selected(FilterBuilder::customFieldKey($name)),
                ['custom_fields' => $this->customFieldAggregation($name)]
            );
        }

        return $aggs;
    }

    private function productCount(): array
    {
        return [
            'reverse_nested' => (object) [],
            'aggs' => [
                'unique' => ['cardinality' => ['field' => 'product_id', 'precision_threshold' => 40000]],
            ],
        ];
    }

    private function variantOptionAggregation(string $name): array
    {
        return [
            'nested' => ['path' => 'variants'],
            'aggs' => [
                'option_values' => [
                    'nested' => ['path' => 'variants.option_values'],
                    'aggs' => [
                        'named' => [
                            'filter' => ['term' => ['variants.option_values.name' => $name]],
                            'aggs' => [
                                'values' => [
                                    'terms' => [
                                        'script' => ['source' => "doc['variants.option_values.value'].value.trim()"],
                                        'size' => $this->config->maxValues,
                                        'order' => ['products' => 'desc'],
                                    ],
                                    'aggs' => [
                                        'products' => $this->productCount(),
                                        'sort' => ['min' => ['field' => 'variants.option_values.sort']],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function customFieldAggregation(string $name): array
    {
        return [
            'nested' => ['path' => 'custom_fields'],
            'aggs' => [
                'named' => [
                    'filter' => ['term' => ['custom_fields.name' => $name]],
                    'aggs' => [
                        'values' => [
                            'terms' => [
                                'script' => ['source' => "doc['custom_fields.value'].value.trim()"],
                                'size' => $this->config->maxValues,
                                'order' => ['products' => 'desc'],
                            ],
                            'aggs' => [
                                'products' => $this->productCount(),
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function scoped(array $filters, ?array $aggs): array
    {
        $agg = ['filter' => $filters === [] ? ['match_all' => (object) []] : ['bool' => ['filter' => $filters]]];
        if ($aggs !== null) {
            $agg['aggs'] = $aggs;
        }

        return $agg;
    }
}
