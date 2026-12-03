<?php

declare(strict_types=1);

namespace StarSearchMini\Http;

use StarSearchMini\Controllers\HealthController;
use StarSearchMini\Controllers\StorefrontFacetsController;
use StarSearchMini\Controllers\StorefrontSearchController;
use StarSearchMini\Embeddings\EmbeddingClient;
use StarSearchMini\Facets\FacetConfig;
use StarSearchMini\Logging\RequestLog;
use StarSearchMini\Requests\SearchRequest;
use StarSearchMini\Search\OpenSearchClient;
use StarSearchMini\Search\SearchException;
use StarSearchMini\Search\SearchTimeoutException;
use StarSearchMini\Search\SemanticSearch;
use Throwable;

final class Kernel
{
    public function __construct(
        private readonly OpenSearchClient $client,
        private readonly string $index,
        private readonly string $facetConfigPath,
        private readonly string $requestLogIndex = '',
        private readonly int $requestTimeoutMs = 0,
        private readonly ?SemanticSearch $semantic = null
    ) {
    }

    public static function fromEnvironment(): self
    {
        $requestLogIndex = getenv('REQUEST_LOG_INDEX');

        return new self(
            new OpenSearchClient(getenv('OPENSEARCH_URL') ?: 'http://localhost:9200'),
            getenv('PRODUCT_INDEX') ?: 'products',
            getenv('FACET_CONFIG') ?: dirname(__DIR__, 2) . '/config/facets.json',
            $requestLogIndex === false ? 'request-log' : $requestLogIndex,
            (int) (getenv('REQUEST_TIMEOUT_MS') ?: 0),
            self::semanticSearch()
        );
    }

    public function log(string $path, string $rawBody, Response $response, string $userAgent): void
    {
        (new RequestLog($this->client, $this->requestLogIndex))->record($path, $rawBody, $response, $userAgent);
    }

    public function handle(string $method, string $path, string $rawBody): Response
    {
        $started = hrtime(true);
        if (str_starts_with($path, '/storefront/')) {
            $this->client->startBudget($this->requestTimeoutMs);
        }

        try {
            return match ([$method, rtrim($path, '/') ?: '/']) {
                ['GET', '/health'] => (new HealthController($this->client, $this->index))->check(),
                ['POST', '/storefront/search'] => (new StorefrontSearchController(
                    $this->client,
                    $this->index,
                    $this->semantic
                ))->search(SearchRequest::fromJson($rawBody)),
                ['POST', '/storefront/facets'] => (new StorefrontFacetsController(
                    $this->client,
                    $this->index,
                    FacetConfig::fromFile($this->facetConfigPath)
                ))->search(SearchRequest::fromJson($rawBody)),
                default => Response::error(404, 'Not found'),
            };
        } catch (BadRequestException $e) {
            return Response::error(400, $e->getMessage());
        } catch (SearchTimeoutException $e) {
            return new Response(504, [
                'error' => $e->getMessage(),
                'took_ms' => round((hrtime(true) - $started) / 1e6, 2),
                'search_calls' => count($this->client->executedQueries()),
            ]);
        } catch (SearchException $e) {
            return Response::error(502, $e->getMessage());
        } catch (Throwable $e) {
            error_log((string) $e);

            return Response::error(500, 'Internal error');
        }
    }

    private static function semanticSearch(): ?SemanticSearch
    {
        $url = getenv('EMBEDDINGS_URL') ?: '';
        if ($url === '' || strtolower(getenv('SEMANTIC_SEARCH') ?: 'on') === 'off') {
            return null;
        }

        return new SemanticSearch(
            new EmbeddingClient($url, (int) (getenv('EMBEDDINGS_TIMEOUT_MS') ?: 300)),
            getenv('SEARCH_PIPELINE') ?: 'hybrid-search',
            (float) (getenv('VECTOR_MIN_SCORE') ?: 0.82)
        );
    }
}
