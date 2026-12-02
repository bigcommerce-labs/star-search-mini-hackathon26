<?php

declare(strict_types=1);

namespace StarSearchMini\Facets;

use RuntimeException;

final class FacetConfig
{
    public function __construct(
        public readonly array $variantOptions,
        public readonly array $customFields,
        public readonly int $maxValues
    ) {
    }

    public static function fromFile(string $path): self
    {
        $data = json_decode((string) @file_get_contents($path), true);
        if (!is_array($data)) {
            throw new RuntimeException('Facet config is missing or invalid: ' . $path);
        }

        return new self(
            array_values(array_map('strval', $data['variant_options'] ?? [])),
            array_values(array_map('strval', $data['custom_fields'] ?? [])),
            (int) ($data['max_values'] ?? 50)
        );
    }
}
