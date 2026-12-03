<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

use StarSearchMini\Requests\SearchRequest;

final class StorefrontSearchQuery implements SearchQueryInterface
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

    public function query(): array
    {
        $filters = new FilterBuilder($this->request);
        $bool = ['filter' => array_merge($filters->base(), $filters->selected())];

        if ($this->request->term !== '') {
            $productCode = TextMatch::productCodeQuery($this->request->term);
            if ($productCode !== null) {
                $bool['must'] = [$productCode];
            } else {
                $bool['must'] = [TextMatch::matching($this->request->term)];
                $bool['should'] = TextMatch::boosts($this->request->term);
            }
        }

        return ['bool' => $bool];
    }

    private function sort(): array
    {
        $tieBreaker = ['product_id' => 'asc'];

        return match ($this->request->sort) {
            'price_asc' => [['price' => 'asc'], $tieBreaker],
            'price_desc' => [['price' => 'desc'], $tieBreaker],
            'newest' => [['created_at' => 'desc'], $tieBreaker],
            'bestselling' => [['total_sold' => 'desc'], $tieBreaker],
            'rating' => [['rating' => 'desc'], ['total_sold' => 'desc'], $tieBreaker],
            default => $this->request->term === ''
                ? [['total_sold' => 'desc'], $tieBreaker]
                : [['_score' => 'desc'], ['total_sold' => 'desc'], $tieBreaker],
        };
    }
}
