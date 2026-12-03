<?php

declare(strict_types=1);

namespace StarSearchMini\Embeddings;

final class EmbeddingClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeoutMs = 300
    ) {
    }

    public function embed(string $text): ?array
    {
        $handle = curl_init(rtrim($this->baseUrl, '/') . '/embed');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => $this->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $this->timeoutMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['texts' => [$text]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($raw === false || $status !== 200) {
            return null;
        }

        $vector = json_decode((string) $raw, true)['vectors'][0] ?? null;

        return is_array($vector) && $vector !== [] ? $vector : null;
    }
}
