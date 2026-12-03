<?php

declare(strict_types=1);

namespace StarSearchMini\Search;

final class OpenSearchClient
{
    private array $executed = [];
    private ?float $deadline = null;

    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds = 10
    ) {
    }

    public function startBudget(int $milliseconds): void
    {
        $this->deadline = $milliseconds > 0 ? microtime(true) + $milliseconds / 1000 : null;
    }

    public function search(string $index, array $body): array
    {
        $timeoutMs = $this->timeoutSeconds * 1000;
        if ($this->deadline !== null) {
            $remainingMs = (int) (($this->deadline - microtime(true)) * 1000);
            if ($remainingMs <= 0) {
                throw new SearchTimeoutException('Search timed out');
            }
            $timeoutMs = min($timeoutMs, $remainingMs);
        }

        $response = $this->request('POST', '/' . rawurlencode($index) . '/_search', $body, $timeoutMs);
        $this->executed[] = [
            'index' => $index,
            'body' => $body,
            'took_ms' => $response['took'] ?? null,
        ];

        return $response;
    }

    public function clusterHealth(): array
    {
        return $this->request('GET', '/_cluster/health');
    }

    public function count(string $index): int
    {
        $response = $this->request('GET', '/' . rawurlencode($index) . '/_count');

        return (int) ($response['count'] ?? 0);
    }

    public function index(string $index, array $document): void
    {
        $this->request('POST', '/' . rawurlencode($index) . '/_doc', $document, 1000);
    }

    public function executedQueries(): array
    {
        return $this->executed;
    }

    private function request(string $method, string $path, ?array $body = null, ?int $timeoutMs = null): array
    {
        $handle = curl_init(rtrim($this->baseUrl, '/') . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => $timeoutMs ?? $this->timeoutSeconds * 1000,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($handle, $options);

        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        $timedOut = curl_errno($handle) === CURLE_OPERATION_TIMEDOUT;
        curl_close($handle);

        if ($timedOut) {
            throw new SearchTimeoutException('Search timed out');
        }
        if ($raw === false) {
            throw new SearchException('Search backend unreachable: ' . $error);
        }

        $decoded = json_decode((string) $raw, true);
        if ($status >= 400 || !is_array($decoded)) {
            $reason = is_array($decoded) ? ($decoded['error']['reason'] ?? 'unknown') : 'invalid response';

            throw new SearchException(sprintf('Search backend error (%d): %s', $status, $reason));
        }

        return $decoded;
    }
}
