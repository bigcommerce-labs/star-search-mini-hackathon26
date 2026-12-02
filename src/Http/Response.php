<?php

declare(strict_types=1);

namespace StarSearchMini\Http;

final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly array $body
    ) {
    }

    public static function ok(array $body): self
    {
        return new self(200, $body);
    }

    public static function error(int $status, string $message): self
    {
        return new self($status, ['error' => $message]);
    }
}
