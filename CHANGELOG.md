# Changelog

## Unreleased

### Fixed

- `date` and `time` columns keep the day and the time of day that the value
  shows. The ORM used to convert every `DateTimeInterface` to the connection's
  zone (UTC by default) before writing it, so the calendar day moved whenever
  the PHP default zone was not UTC:
  - east of UTC, a date at local midnight was stored one day earlier (in
    `Asia/Tokyo`, `2026-12-01` became `2026-11-30`);
  - in `America/Sao_Paulo`, any value after 21:00 local time became the next
    day.

  `date` and `time` columns now have the `date` and `time` typecast rules. The
  ORM writes them as `Y-m-d` and `H:i:s` in the value's own zone, without
  conversion. They are still read at midnight, or at that time of day, in the
  connection's zone, so values that are read and written again stay the same.
  `datetime` and `timestamp` columns are not affected.

  **Upgrade notes:**
  - Compile the schema again: a cached schema keeps the old `datetime` rule for
    these columns.
  - Values that the ORM wrote to `date` and `time` columns before this release,
    while the default zone was not UTC, may hold a shifted day or time. The ORM
    cannot tell a shifted value from a correct one, so nothing repairs them
    automatically.
  - The query builder does not know column types: pass
    `$date->format('Y-m-d')` for a `date` column.
