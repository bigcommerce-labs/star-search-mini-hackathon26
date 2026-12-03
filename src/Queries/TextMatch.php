<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

final class TextMatch
{
    private const FIELDS = ['name', 'keywords^2', 'brand.text', 'categories.text', 'description^4'];
    private const PRODUCT_CODE = '/^[a-z]{3}(?:-[a-z]{1,4})+-\d{1,6}$/i';
    private const COMPLETE_PRODUCT_CODE = '/^[a-z]{3}(?:-[a-z]{1,4})+-\d{6}$/i';
    private const CATEGORY_BOOST = 8;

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
        return array_merge(
            [
                ['match_phrase' => ['description' => ['query' => $term, 'slop' => 3, 'boost' => 2]]],
            ],
            self::categoryBoosts($term)
        );
    }

    private static function categoryBoosts(string $term): array
    {
        $tokens = preg_split('/\s+/', strtolower(trim($term)), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === []) {
            return [];
        }

        $candidates = [];
        foreach ($tokens as $token) {
            $token = preg_replace('/(^[^a-z0-9]+|[^a-z0-9]+$)/i', '', $token);
            if ($token === null || $token === '' || strlen($token) < 3) {
                continue;
            }
            $candidates[] = self::titleCasePhrase($token);
        }

        for ($i = 0; $i < count($tokens) - 1; $i++) {
            $a = preg_replace('/(^[^a-z0-9]+|[^a-z0-9]+$)/i', '', $tokens[$i]);
            $b = preg_replace('/(^[^a-z0-9]+|[^a-z0-9]+$)/i', '', $tokens[$i + 1]);
            if ($a === null || $b === null || $a === '' || $b === '') {
                continue;
            }
            if (strlen($a) < 3 || strlen($b) < 3) {
                continue;
            }
            $candidates[] = self::titleCasePhrase($a . ' ' . $b);
        }

        $candidates = array_values(array_unique($candidates));

        return array_map(
            static fn(string $candidate): array => [
                'term' => ['categories' => ['value' => $candidate, 'boost' => self::CATEGORY_BOOST]],
            ],
            $candidates
        );
    }

    private static function titleCasePhrase(string $phrase): string
    {
        $words = preg_split('/\s+/', $phrase, -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || $words === []) {
            return '';
        }

        return implode(' ', array_map(self::titleCaseWord(...), $words));
    }

    private static function titleCaseWord(string $word): string
    {
        $parts = explode('-', $word);

        return implode('-', array_map(static fn(string $part): string => $part === '' ? '' : ucfirst($part), $parts));
    }
}
