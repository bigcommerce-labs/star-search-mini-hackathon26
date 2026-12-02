<?php

declare(strict_types=1);

namespace StarSearchMini\Logging;

use StarSearchMini\Http\Response;
use StarSearchMini\Search\OpenSearchClient;
use Throwable;

final class RequestLog
{
    private const ENDPOINTS = [
        '/storefront/search' => 'search',
        '/storefront/facets' => 'facets',
    ];

    public function __construct(
        private readonly OpenSearchClient $client,
        private readonly string $index
    ) {
    }

    public function record(string $path, string $rawBody, Response $response, string $userAgent): void
    {
        $endpoint = self::ENDPOINTS[rtrim($path, '/')] ?? null;
        if ($this->index === '' || $endpoint === null) {
            return;
        }

        $request = json_decode($rawBody === '' ? '{}' : $rawBody, true);
        $request = is_array($request) ? $request : [];
        unset($request['debug']);
        $filters = $this->filterNames($request['filters'] ?? []);
        $term = trim((string) ($request['term'] ?? ''));
        $sort = (string) ($request['sort'] ?? 'relevance');
        $page = (int) ($request['page'] ?? 1);

        try {
            $this->client->index($this->index, [
                '@timestamp' => gmdate('Y-m-d\TH:i:s') . sprintf('.%03dZ', (int) (fmod(microtime(true), 1) * 1000)),
                'endpoint' => $endpoint,
                'status' => $response->status,
                'took_ms' => $response->body['took_ms'] ?? null,
                'search_took_ms' => $response->body['search_took_ms'] ?? null,
                'search_calls' => $response->body['search_calls'] ?? null,
                'total' => $response->body['total'] ?? null,
                'client' => stripos($userAgent, 'Mozilla') === false ? 'bot' : 'browser',
                'user_agent' => $userAgent,
                'signature' => implode(' ', array_filter([
                    $endpoint,
                    $term === '' ? 'browse' : 'term',
                    $filters === [] ? null : 'filters[' . implode(',', $filters) . ']',
                    $sort === 'relevance' ? null : 'sort:' . $sort,
                    $page > 1 ? 'paged' : null,
                ])),
                'term' => $term === '' ? null : $term,
                'filters' => $filters,
                'sort' => $sort,
                'page' => $page,
                'limit' => (int) ($request['limit'] ?? 20),
                'request' => json_encode($request === [] ? (object) [] : $request, JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable) {
        }
    }

    private function filterNames(mixed $filters): array
    {
        if (!is_array($filters)) {
            return [];
        }

        $names = [];
        foreach ($filters as $name => $value) {
            if (in_array($name, ['options', 'custom_fields'], true) && is_array($value)) {
                foreach (array_keys($value) as $nested) {
                    $names[] = ($name === 'options' ? 'option:' : 'custom_field:') . $nested;
                }
            } else {
                $names[] = (string) $name;
            }
        }
        sort($names);

        return $names;
    }
}
