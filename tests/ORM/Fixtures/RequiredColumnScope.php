<?php

// phpcs:ignoreFile
declare(strict_types=1);

namespace Arcano\ORM\Tests\Fixtures;

use Arcano\ORM\Select\QueryBuilder;
use Arcano\ORM\Select\RequiredScopeInterface;

/**
 * Tenant-like required scope: keeps the rows whose column has the given value. It does
 * not call wrapWhere() itself, so the tests also prove that Arcano encloses the other
 * conditions before applying a required scope.
 */
final class RequiredColumnScope implements RequiredScopeInterface
{
    public function __construct(
        private string $column,
        private mixed $value,
    ) {}

    public function apply(QueryBuilder $query): void
    {
        $query->where($this->column, $this->value);
    }
}
