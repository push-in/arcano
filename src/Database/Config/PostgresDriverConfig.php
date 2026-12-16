<?php

/**
 * This file is part of Cycle Database package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Arcano\Database\Config;

use Arcano\Database\Config\Postgres\ConnectionConfig;
use Arcano\Database\Driver\Postgres\PostgresDriver;

/**
 * @template-extends DriverConfig<ConnectionConfig>
 */
class PostgresDriverConfig extends DriverConfig
{
    /**
     * Default public schema name for all postgres connections.
     *
     * @var non-empty-string
     */
    public const DEFAULT_SCHEMA = 'public';

    /**
     * Default client encoding (`SET NAMES`) of every connection.
     *
     * @var non-empty-string
     */
    public const DEFAULT_ENCODING = 'UTF-8';

    /**
     * Client encoding sent with `SET NAMES` when the driver connects.
     *
     * Keep UTF8 unless the application needs another encoding, and pass
     * values as bound parameters: in multibyte client encodings such as SJIS,
     * BIG5 or GBK a 0x5C byte can be the second byte of a character, which is
     * what string-escaping injections rely on.
     *
     * @var non-empty-string
     *
     * @psalm-readonly-allow-private-mutation
     */
    public string $encoding;

    /**
     * @var non-empty-array<non-empty-string>
     *
     * @psalm-readonly-allow-private-mutation
     */
    public array $schema;

    /**
     * @param iterable<non-empty-string>|non-empty-string $schema List of available Postgres
     *        schemas for "search path" (See also {@link https://www.postgresql.org/docs/9.6/ddl-schemas.html}).
     *        The first parameter's item will be used as default schema.
     * @param non-empty-string $encoding Client encoding sent with `SET NAMES` on connect
     *        (default `UTF-8`). Letters, digits, `_` and `-` only.
     *
     * {@inheritDoc}
     */
    public function __construct(
        ConnectionConfig $connection,
        iterable|string $schema = self::DEFAULT_SCHEMA,
        string $driver = PostgresDriver::class,
        bool $reconnect = true,
        string $timezone = 'UTC',
        bool $queryCache = true,
        bool $readonlySchema = false,
        bool $readonly = false,
        array $options = [],
        string $encoding = self::DEFAULT_ENCODING,
    ) {
        /** @psalm-suppress ArgumentTypeCoercion */
        parent::__construct(
            connection: $connection,
            driver: $driver,
            reconnect: $reconnect,
            timezone: $timezone,
            queryCache: $queryCache,
            readonlySchema: $readonlySchema,
            readonly: $readonly,
            options: $options,
        );

        $this->schema = $this->bootSchema($schema);
        $this->encoding = self::validEncoding($encoding);
    }

    /**
     * A PostgreSQL encoding name or alias (`UTF8`, `UTF-8`, `LATIN1`,
     * `WIN1252`, `EUC_JP`, ...): letters, digits, `_` and `-` only, so the
     * value can never close the quoted literal it is sent in.
     *
     * @return non-empty-string
     *
     * @throws \InvalidArgumentException
     */
    public static function validEncoding(string $encoding): string
    {
        if (\preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $encoding) !== 1) {
            throw new \InvalidArgumentException(\sprintf(
                'Invalid Postgres client encoding %s: use an encoding name such as UTF8 or LATIN1.',
                \json_encode($encoding, \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE),
            ));
        }

        return $encoding;
    }

    /**
     * @param iterable<non-empty-string>|non-empty-string $schema
     *
     * @return array<non-empty-string>
     */
    private function bootSchema(iterable|string $schema): array
    {
        // Cast any schema config variants to array
        $schema = match (true) {
            $schema instanceof \Traversable => \iterator_to_array($schema),
            \is_string($schema) => [$schema],
            default => $schema,
        };

        // Fill array by default in case that result array is empty
        if ($schema === []) {
            $schema = [self::DEFAULT_SCHEMA];
        }

        // Remove schema duplications
        return \array_values(\array_unique($schema));
    }
}
