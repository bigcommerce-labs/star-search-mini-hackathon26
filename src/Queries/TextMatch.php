<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

final class TextMatch
{
    private const FIELDS = ['name', 'keywords^2', 'brand.text', 'categories.text', 'description^4'];

    public static function matching(string $term): array
    {
        return [
            'bool' => [
                'should' => [
                    [
                        'multi_match' => [
                            'query' => $term,
                            'type' => 'cross_fields',
                            'fields' => self::FIELDS,
                            'operator' => 'or',
                        ],
                    ],
                    ['match' => ['sku.prefix' => ['query' => $term]]],
                ],
                'minimum_should_match' => 1,
            ],
        ];
    }

    public static function boosts(string $term): array
    {
        return [
            ['match_phrase' => ['description' => ['query' => $term, 'slop' => 3, 'boost' => 2]]],
        ];
    }
}
