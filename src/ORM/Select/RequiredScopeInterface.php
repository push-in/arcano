<?php

declare(strict_types=1);

namespace Arcano\ORM\Select;

/**
 * A scope that queries cannot drop by accident, such as tenant isolation or a global
 * soft-delete filter.
 *
 * A plain {@see ScopeInterface} is replaced by any scope given to a query. When the
 * source of a role carries a required scope (registered with `Schema::SCOPE`), Arcano
 * applies it to every query that reads the role — the root of a {@see \Arcano\ORM\Select}
 * as well as joined, post-loaded, pivot and morphed relations — whatever the query asks:
 *
 * - `$select->scope($extra)` and `load(..., ['scope' => $extra])` apply `$extra` and
 *   then the required scope, instead of replacing it;
 * - `$select->scope()`, `$select->scope(null)` and `load(..., ['scope' => false])`
 *   remove only the extra scope;
 * - a `Select` created without a repository applies it too.
 *
 * Before applying the required scope, Arcano encloses the WHERE (or JOIN ON) conditions
 * registered so far in parentheses ({@see QueryBuilder::wrapWhere()}), so a user
 * `orWhere()` cannot bypass it.
 *
 * The only way to read the rows outside the required scope is
 * {@see \Arcano\ORM\Select::withoutRequiredScope()}. SQL written by hand through the
 * database layer is not covered.
 */
interface RequiredScopeInterface extends ScopeInterface {}
