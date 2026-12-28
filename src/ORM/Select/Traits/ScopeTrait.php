<?php

declare(strict_types=1);

namespace Arcano\ORM\Select\Traits;

use Arcano\ORM\Select\RequiredScopeInterface;
use Arcano\ORM\Select\ScopeInterface;
use Arcano\ORM\Select\QueryBuilder;
use Arcano\Database\Query\SelectQuery;

/**
 * Provides the ability to assign the scope to the AbstractLoader.
 *
 * @internal
 */
trait ScopeTrait
{
    protected ?ScopeInterface $scope = null;

    /**
     * Associate scope with the selector. A required scope of the source
     * ({@see RequiredScopeInterface}) still applies after this one.
     */
    public function setScope(?ScopeInterface $scope = null): self
    {
        $this->scope = $scope;

        return $this;
    }

    abstract public function getAlias(): string;

    protected function applyScope(SelectQuery $query): SelectQuery
    {
        $this->applyScopes(new QueryBuilder($query, $this));

        return $query;
    }

    /**
     * Applies the scope of the loader, then the required scope of its source.
     */
    private function applyScopes(QueryBuilder $builder): void
    {
        $required = $this->requiredScope();
        if ($this->scope !== null && $this->scope !== $required) {
            $this->scope->apply($builder);
        }
        if ($required !== null && !$this->requiredScopeLifted()) {
            // Keep user and extra-scope conditions joined by OR from bypassing it.
            $builder->wrapWhere();
            $required->apply($builder);
        }
    }

    abstract protected function requiredScope(): ?RequiredScopeInterface;

    abstract protected function requiredScopeLifted(): bool;
}
