<?php

declare(strict_types=1);

namespace StarSearchMini\ResponseParsers;

use StarSearchMini\Facets\FacetConfig;
use StarSearchMini\Queries\StorefrontFacetsQuery;
use StarSearchMini\Requests\SearchRequest;

final class StorefrontFacetsParser
{
    public function __construct(private readonly FacetConfig $config)
    {
    }

    public function parse(array $response, SearchRequest $request): array
    {
        $aggs = $response['aggregations'] ?? [];
        $facets = [];

        foreach (array_keys(StorefrontFacetsQuery::TERM_FACET_SIZES) as $name) {
            $selected = $request->termFilters[$name] ?? [];
            $facets[] = [
                'name' => $name,
                'type' => 'attribute',
                'values' => array_map(
                    static fn (array $bucket): array => [
                        'value' => (string) $bucket['key'],
                        'count' => (int) $bucket['doc_count'],
                        'selected' => in_array((string) $bucket['key'], $selected, true),
                    ],
                    $aggs[$name]['values']['buckets'] ?? []
                ),
            ];
        }

        foreach (['price', 'rating'] as $name) {
            $facets[] = [
                'name' => $name,
                'type' => 'range',
                'values' => array_map(
                    static fn (array $bucket): array => [
                        'value' => (string) $bucket['key'],
                        'count' => (int) $bucket['doc_count'],
                        'from' => $bucket['from'] ?? null,
                        'to' => $bucket['to'] ?? null,
                    ],
                    $aggs[$name]['values']['buckets'] ?? []
                ),
            ];
        }

        foreach ($this->config->variantOptions as $position => $name) {
            $buckets = $aggs[StorefrontFacetsQuery::optionAggName($position)]['variants']['option_values']['named']
                ['values']['buckets'] ?? [];
            $facet = $this->nestedFacet($name, 'variant_option', $buckets, $request->optionFilters[$name] ?? []);
            if ($facet !== null) {
                $facets[] = $facet;
            }
        }

        foreach ($this->config->customFields as $position => $name) {
            $buckets = $aggs[StorefrontFacetsQuery::customFieldAggName($position)]['custom_fields']['named']
                ['values']['buckets'] ?? [];
            $facet = $this->nestedFacet($name, 'custom_field', $buckets, $request->customFieldFilters[$name] ?? []);
            if ($facet !== null) {
                $facets[] = $facet;
            }
        }

        return [
            'total' => (int) ($aggs['all']['doc_count'] ?? 0),
            'facets' => $facets,
        ];
    }

    private function nestedFacet(string $name, string $type, array $buckets, array $selected): ?array
    {
        if ($buckets === []) {
            return null;
        }

        if ($type === 'variant_option') {
            usort(
                $buckets,
                static fn (array $a, array $b): int => ($a['sort']['value'] ?? 0) <=> ($b['sort']['value'] ?? 0)
            );
        }

        return [
            'name' => $name,
            'type' => $type,
            'values' => array_map(
                static fn (array $bucket): array => [
                    'value' => (string) $bucket['key'],
                    'count' => (int) ($bucket['products']['doc_count'] ?? ($bucket['products']['unique']['value'] ?? 0)),
                    'selected' => in_array((string) $bucket['key'], $selected, true),
                ],
                $buckets
            ),
        ];
    }
}
