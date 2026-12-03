<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

final class TextMatch
{
    private const FIELDS = ['name', 'keywords^2', 'brand.text', 'categories.text', 'description^4'];
    private const PRODUCT_CODE = '/^[a-z]{3}(?:-[a-z]{1,4})+-\d{1,6}$/i';
    private const COMPLETE_PRODUCT_CODE = '/^[a-z]{3}(?:-[a-z]{1,4})+-\d{6}$/i';

    public static function productCodeQuery(string $term): ?array
    {
        if (!preg_match(self::PRODUCT_CODE, $term)) {
            return null;
        }

        $value = strtolower($term);

        $sku = preg_match(self::COMPLETE_PRODUCT_CODE, $term)
            ? ['term' => ['sku' => ['value' => $value]]]
            : ['prefix' => ['sku' => ['value' => $value]]];

        $variants = preg_match(self::COMPLETE_PRODUCT_CODE, $term)
            ? ['nested' => ['path' => 'variants', 'query' => ['term' => ['variants.sku' => ['value' => $value]]]]]
            : ['nested' => ['path' => 'variants', 'query' => ['prefix' => ['variants.sku' => ['value' => $value]]]]];

        return ['bool' => ['should' => [$sku, $variants], 'minimum_should_match' => 1]];
    }

    public static function matching(string $term): array
    {
        $productCode = self::productCodeQuery($term);
        if ($productCode !== null) {
            return $productCode;
        }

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
