<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

use StarSearchMini\Requests\SearchRequest;

final class FilterBuilder
{
    public const FIELDS = [
        'brand' => 'brand',
        'category' => 'categories',
    ];

    public function __construct(private readonly SearchRequest $request)
    {
    }

    public static function optionKey(string $name): string
    {
        return 'option:' . $name;
    }

    public static function customFieldKey(string $name): string
    {
        return 'custom_field:' . $name;
    }

    public function base(): array
    {
        return [['term' => ['is_visible' => true]]];
    }

    public function selected(?string $except = null): array
    {
        $filters = [];

        foreach ($this->request->termFilters as $name => $values) {
            if ($name !== $except) {
                $filters[] = ['terms' => [self::FIELDS[$name] => $values]];
            }
        }

        if ($except !== 'price' && ($this->request->minPrice !== null || $this->request->maxPrice !== null)) {
            $range = [];
            if ($this->request->minPrice !== null) {
                $range['gte'] = $this->request->minPrice;
            }
            if ($this->request->maxPrice !== null) {
                $range['lte'] = $this->request->maxPrice;
            }
            $filters[] = ['range' => ['price' => $range]];
        }

        if ($except !== 'rating' && $this->request->minRating !== null) {
            $filters[] = ['range' => ['rating' => ['gte' => $this->request->minRating]]];
        }

        $variantFilter = $this->variantFilter($except);
        if ($variantFilter !== null) {
            $filters[] = $variantFilter;
        }

        foreach ($this->request->customFieldFilters as $name => $values) {
            if (self::customFieldKey($name) !== $except) {
                $filters[] = [
                    'nested' => [
                        'path' => 'custom_fields',
                        'query' => [
                            'bool' => [
                                'filter' => [
                                    ['term' => ['custom_fields.name' => $name]],
                                    ['terms' => ['custom_fields.value' => $values]],
                                ],
                            ],
                        ],
                    ],
                ];
            }
        }

        return $filters;
    }

    private function variantFilter(?string $except): ?array
    {
        $options = [];
        foreach ($this->request->optionFilters as $name => $values) {
            if (self::optionKey($name) !== $except) {
                $options[] = [
                    'nested' => [
                        'path' => 'variants.option_values',
                        'query' => [
                            'bool' => [
                                'filter' => [
                                    ['term' => ['variants.option_values.name' => $name]],
                                    ['terms' => ['variants.option_values.value' => $values]],
                                ],
                            ],
                        ],
                    ],
                ];
            }
        }

        if ($options === []) {
            return null;
        }

        return [
            'nested' => [
                'path' => 'variants',
                'query' => ['bool' => ['filter' => $options]],
            ],
        ];
    }
}
