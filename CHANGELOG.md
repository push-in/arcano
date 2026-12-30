# Changelog

## 0.2.16 - 2026-12-30

### Added

- `Database::afterCommit(callable $callback)` (and `Driver::afterCommit()`) runs
  a callback once the writes made so far are committed, like Laravel's
  `DB::afterCommit()`: right away outside a transaction, else after the
  outermost transaction commits. A callback registered inside a nested
  transaction (savepoint) waits for the enclosing one when the savepoint is
  released and is dropped when it is rolled back; a rollback, a failed
  `COMMIT`, a disconnect or `DatabaseManager::rollbackOpenTransactions()`
  drops every waiting callback. An implicit commit, such as DDL on MySQL,
  drops them too, even though the data is committed. Callbacks run in
  registration order after the `COMMIT` returns. Packages that index, mail or
  broadcast what an entity write changed can use it to act only on committed
  data.
- `Arcano\ORM\Select\RequiredScopeInterface`: a scope that queries cannot
  drop, for tenant isolation or a global soft-delete filter. Set as the
  `Schema::SCOPE` of a role, it applies to every `Select` of the role (also one
  built without the repository) and to its joined, post-loaded, pivot and
  morphed relations. `Select::scope($extra)` and `load(..., ['scope' => $extra])`
  apply `$extra` and then the required scope, instead of replacing it;
  `scope()`, `scope(null)` and `'scope' => false` remove only the extra scope.
  The conditions registered before it are enclosed in parentheses, so an
  `orWhere()` cannot bypass it. Plain `ScopeInterface` scopes are unchanged.
- `Select::withoutRequiredScope()` reads the rows of the role and of the
  relations the select loads outside their required scopes, for
  administration jobs. The entities it reads stay in the heap, where later
  promises resolve to them, so clean the heap after such a job.

### Fixed

- A many-to-many relation loaded with a join (`INLOAD`) put the pivot
  conditions (`THROUGH_WHERE` and the scope of the pivot entity) on the join of
  the target table. With the `LEFT JOIN` of `INLOAD`, the pivot rows they
  exclude were still loaded, so the relation could hold a target twice. They
  are now on the pivot join, as in the post-load query.

## 0.2.15 - 2026-12-16

### Added

- `PostgresDriverConfig` takes the connection's client encoding:
  `new PostgresDriverConfig($connection, encoding: 'LATIN1')`. The driver sends
  it with `SET NAMES` when it connects, in place of the `'UTF-8'` that was
  hard-coded; the default is still `UTF-8`. The value must be an encoding name
  (letters, digits, `_` and `-`). Anything else, such as a quote or a
  semicolon, throws `InvalidArgumentException` when the config is built, and
  the driver checks and quotes it again before sending it. Keep UTF8 unless
  the application needs another encoding, and prefer bound parameters.

## 0.2.14 - 2026-12-16

### Fixed

- New migration file names (`FileRepository::registerMigration()`, which
  package publishers such as Nimbus use) are stamped in UTC, like Phinx and the
  PAM CLI `make:migration`. They used to take the PHP default time zone, so
  east of UTC a migration created after publishing a package's tables sorted
  before them, and `migrate` on a fresh database failed (for example, a
  migration altering `roles` ran before the one that creates it, in
  `Europe/Berlin`). Existing files are not renamed. West of UTC the change
  keeps the creation order. East of UTC, a file published by an older version
  less than the zone offset ago (one hour in `Europe/Berlin`) carries a stamp
  ahead of UTC: check the order with `migrate:status` before publishing again
  right after the upgrade.
- Migrations are ordered by their file stamp read as UTC. Reading it in the
  PHP default time zone moved a stamp inside a skipped daylight-saving hour
  (`20270328.023000` in `Europe/Berlin`) an hour forward, behind a file
  created after it. The `created_at` value stored in the migrations table does
  not change.

## 0.2.13 - 2026-12-11

### Fixed

- A migration file without a named class (a Laravel-style
  `return new class extends Migration { ... };`, or a `.php` file with no
  class) now fails every `migrate*` command with a `RepositoryException` that
  names the file and says a named class extending
  `Arcano\Migrations\Migration` is required. It used to stop them with
  `Undefined array key 0` and a `class_exists()` `TypeError` that named
  neither the file nor the cause.

## 0.2.12 - 2026-12-09

### Fixed

- `date` and `time` columns keep the day and the time of day that the value
  shows. The ORM used to convert every `DateTimeInterface` to the connection's
  zone (UTC by default) before writing it, so the calendar day moved whenever
  the PHP default zone was not UTC:
  - east of UTC, a date at local midnight was stored one day earlier (in
    `Asia/Tokyo`, `2026-12-01` became `2026-11-30`);
  - in `America/Sao_Paulo`, any value after 21:00 local time became the next
    day.

  `date` and `time` columns now have the `date` and `time` typecast rules.
  Before writing, the ORM anchors the day (and, for `time`, the time of day)
  that the value shows in the connection's zone, so the driver's conversion no
  longer moves it. The stored format does not change: SQLite still holds
  `2026-12-01 00:00:00`, and other databases a `DATE` or `TIME` value. The
  ORM's `where` on these fields compares the same way: `where('day', $date)`,
  operators, `between`, `in` and the array forms. Values are still read at
  midnight, or at that time of day, in the connection's zone, so values that
  are read and written again stay the same. `datetime` and `timestamp` columns
  are not affected.

  **Upgrade notes:**
  - Compile the schema again: a cached schema keeps the old `datetime` rule for
    these columns. In a Nimbus app, run `pam exec bin/nimbus schema:clear` (or
    `schema:cache` where production reads the cached schema).
  - Values that the ORM wrote to `date` and `time` columns before this release,
    while the default zone was not UTC, may hold a shifted day or time. The ORM
    cannot tell a shifted value from a correct one, so nothing repairs them
    automatically.
  - The query builder (`$database->select()`, `$database->table()`) does not
    know column types and does not change: a `DateTimeInterface` parameter is
    still converted to the connection's zone. To compare a `date` column there,
    anchor the value as the ORM does:
    `new \DateTimeImmutable($date->format('Y-m-d'), $database->getDriver()->getTimezone())`.
