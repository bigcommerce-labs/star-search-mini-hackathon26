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
                            'operator' => 'and',
                            'boost' => 3,
                        ],
                    ],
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
            self::categoryBoosts($term),
            [
                ['match_phrase' => ['description' => ['query' => $term, 'slop' => 3, 'boost' => 2]]],
            ]
        );
    }

    private static function categoryBoosts(string $term): array
    {
        $tokens = preg_split('/\s+/', trim($term));
        if ($tokens === false) {
            return [];
        }

        $tokens = array_values(array_filter(array_map(self::normalizeToken(...), $tokens), static fn (string $token): bool => $token !== ''));
        if ($tokens === []) {
            return [];
        }

        $phrases = [];
        foreach ($tokens as $token) {
            $phrases[] = $token;
        }
        for ($i = 0; $i < count($tokens) - 1; $i++) {
            $phrases[] = $tokens[$i] . ' ' . $tokens[$i + 1];
        }
        $phrases = array_values(array_unique($phrases));

        $boosts = [];
        foreach ($phrases as $phrase) {
            $category = self::categoryCase($phrase);
            if ($category === '') {
                continue;
            }

            $boost = str_contains($phrase, ' ') ? 10 : 6;
            $boosts[] = [
                'constant_score' => [
                    'filter' => ['term' => ['categories' => $category]],
                    'boost' => $boost,
                ],
            ];
        }

        return $boosts;
    }

    private static function normalizeToken(string $token): string
    {
        $token = trim($token);
        $token = trim($token, " \t\n\r\0\x0B\"'()[]{}.,;:!?");

        return $token;
    }

    private static function categoryCase(string $text): string
    {
        return ucwords(strtolower($text), " -");
    }
}
