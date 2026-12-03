<?php

declare(strict_types=1);

namespace StarSearchMini\Search;

final class TermClassifier
{
    public static function isProductCode(string $term): bool
    {
        return $term !== ''
            && preg_match('/\s/', $term) !== 1
            && preg_match('/^[A-Za-z]{3}(?:-[A-Za-z0-9]{1,10})+(?:-[0-9]{1,6})?$/', $term) === 1;
    }
}
