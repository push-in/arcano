# Changelog

## Unreleased

### Added

- `PostgresDriverConfig` takes the connection's client encoding:
  `new PostgresDriverConfig($connection, encoding: 'LATIN1')`. The driver sends
  it with `SET NAMES` when it connects, in place of the `'UTF-8'` that was
  hard-coded; the default is still `UTF-8`. The value must be an encoding name
  (letters, digits, `_` and `-`). Anything else, such as a quote or a
  semicolon, throws `InvalidArgumentException` when the config is built, and
  the driver checks and quotes it again before sending it. Keep UTF8 unless
  the application needs another encoding, and prefer bound parameters.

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
