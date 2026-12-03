<?php

declare(strict_types=1);

namespace StarSearchMini\Queries;

interface SearchQueryInterface extends QueryInterface
{
    public function countQuery(): array;
}
