<?php

declare(strict_types=1);

namespace StarSearchMini\Requests;

use StarSearchMini\Http\BadRequestException;

final class SearchRequest
{
    public const SORTS = ['relevance', 'price_asc', 'price_desc', 'newest', 'bestselling', 'rating'];
    public const TERM_FILTERS = ['brand', 'category'];
    private const MAX_TERM_LENGTH = 200;
    private const MAX_LIMIT = 100;
    private const MAX_WINDOW = 10000;
    private const MAX_NAMED_FILTERS = 20;

    public function __construct(
        public readonly string $term,
        public readonly array $termFilters,
        public readonly array $optionFilters,
        public readonly array $customFieldFilters,
        public readonly ?float $minPrice,
        public readonly ?float $maxPrice,
        public readonly ?float $minRating,
        public readonly string $sort,
        public readonly int $page,
        public readonly int $limit,
        public readonly bool $debug
    ) {
    }

    public static function fromJson(string $json): self
    {
        $data = $json === '' ? [] : json_decode($json, true);
        if (!is_array($data)) {
            throw new BadRequestException('Request body must be a JSON object');
        }

        return self::fromArray($data);
    }

    public static function fromArray(array $data): self
    {
        $term = trim((string) ($data['term'] ?? ''));
        if (mb_strlen($term) > self::MAX_TERM_LENGTH) {
            throw new BadRequestException('term is too long');
        }

        $filters = $data['filters'] ?? [];
        if (!is_array($filters)) {
            throw new BadRequestException('filters must be an object');
        }

        $termFilters = [];
        foreach (self::TERM_FILTERS as $name) {
            $values = self::values($filters[$name] ?? []);
            if ($values !== []) {
                $termFilters[$name] = $values;
            }
        }

        $price = $filters['price'] ?? [];
        if (!is_array($price)) {
            throw new BadRequestException('filters.price must be an object');
        }

        $sort = (string) ($data['sort'] ?? 'relevance');
        if (!in_array($sort, self::SORTS, true)) {
            throw new BadRequestException('sort must be one of: ' . implode(', ', self::SORTS));
        }

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['limit'] ?? 20);
        if ($page < 1 || $limit < 1 || $limit > self::MAX_LIMIT) {
            throw new BadRequestException('page must be >= 1 and limit between 1 and ' . self::MAX_LIMIT);
        }
        if ($page * $limit > self::MAX_WINDOW) {
            throw new BadRequestException('page is beyond the result window of ' . self::MAX_WINDOW);
        }

        return new self(
            $term,
            $termFilters,
            self::namedFilters($filters['options'] ?? [], 'filters.options'),
            self::namedFilters($filters['custom_fields'] ?? [], 'filters.custom_fields'),
            self::number($price['min'] ?? null, 'filters.price.min'),
            self::number($price['max'] ?? null, 'filters.price.max'),
            self::number($filters['min_rating'] ?? null, 'filters.min_rating'),
            $sort,
            $page,
            $limit,
            (bool) ($data['debug'] ?? false)
        );
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }

    private static function namedFilters(mixed $filters, string $field): array
    {
        if (!is_array($filters)) {
            throw new BadRequestException($field . ' must be an object of name to values');
        }
        if (count($filters) > self::MAX_NAMED_FILTERS) {
            throw new BadRequestException($field . ' has too many entries');
        }

        $named = [];
        foreach ($filters as $name => $values) {
            $values = self::values($values);
            if ($values !== []) {
                $named[(string) $name] = $values;
            }
        }

        return $named;
    }

    private static function values(mixed $values): array
    {
        if (!is_array($values)) {
            $values = [$values];
        }

        return array_values(array_unique(array_filter(array_map('strval', $values), 'strlen')));
    }

    private static function number(mixed $value, string $field): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new BadRequestException($field . ' must be a number');
        }

        return (float) $value;
    }
}
