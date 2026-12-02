<?php

declare(strict_types=1);

namespace StarSearchMini\ResponseParsers;

use StarSearchMini\Requests\SearchRequest;

final class StorefrontSearchParser
{
    public function parse(array $response, array $count, SearchRequest $request): array
    {
        $products = [];
        foreach (array_slice($response['hits']['hits'] ?? [], $request->offset()) as $hit) {
            $source = $hit['_source'] ?? [];
            $products[] = [
                'id' => $source['product_id'] ?? null,
                'name' => $source['name'] ?? null,
                'sku' => $source['sku'] ?? null,
                'brand' => $source['brand'] ?? null,
                'categories' => $source['categories'] ?? [],
                'price' => $source['price'] ?? null,
                'rating' => $source['rating'] ?? null,
                'score' => $hit['_score'] ?? null,
            ];
        }

        return [
            'total' => (int) ($count['hits']['total']['value'] ?? 0),
            'total_is_exact' => ($count['hits']['total']['relation'] ?? 'eq') === 'eq',
            'page' => $request->page,
            'limit' => $request->limit,
            'products' => $products,
        ];
    }
}
