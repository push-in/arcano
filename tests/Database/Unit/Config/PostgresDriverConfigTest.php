<?php

declare(strict_types=1);

namespace Arcano\Database\Tests\Unit\Config;

use Arcano\Database\Config\Postgres\DsnConnectionConfig;
use Arcano\Database\Config\PostgresDriverConfig;
use Arcano\Database\Driver\Postgres\PostgresDriver;
use PHPUnit\Framework\TestCase;

final class PostgresDriverConfigTest extends TestCase
{
    public function testSetState(): void
    {
        $config = new PostgresDriverConfig(
            connection: new DsnConnectionConfig($dsn = 'dsn'),
            schema: $schema = PostgresDriverConfig::DEFAULT_SCHEMA,
            driver: $driver = PostgresDriver::class,
            reconnect: $reconnect = true,
            timezone: $timezone = 'UTC',
            queryCache: $queryCache = true,
            readonlySchema: $readonlySchema = false,
            readonly: $readonly = false,
        );

        $exported = \var_export($config, true);

        /** @var PostgresDriverConfig $recoveredConfig */
        eval('$recoveredConfig = ' . $exported . ';');

        $this->assertInstanceOf(DsnConnectionConfig::class, $recoveredConfig->connection);
        $this->assertSame("pgsql:$dsn", $recoveredConfig->connection->getDsn());
        $this->assertIsArray($recoveredConfig->schema);
        $this->assertCount(1, $recoveredConfig->schema);
        $this->assertSame($schema, $recoveredConfig->schema[0]);
        $this->assertSame($driver, $recoveredConfig->driver);
        $this->assertSame($reconnect, $recoveredConfig->reconnect);
        $this->assertSame($timezone, $recoveredConfig->timezone);
        $this->assertSame($queryCache, $recoveredConfig->queryCache);
        $this->assertSame($readonlySchema, $recoveredConfig->readonlySchema);
        $this->assertSame($readonly, $recoveredConfig->readonly);
        $this->assertSame(PostgresDriverConfig::DEFAULT_ENCODING, $recoveredConfig->encoding);
    }

    public function testTheClientEncodingDefaultsToUtf8(): void
    {
        $config = new PostgresDriverConfig(new DsnConnectionConfig('dsn'));

        $this->assertSame('UTF-8', $config->encoding);
    }

    public function testACustomClientEncodingSurvivesExport(): void
    {
        $config = new PostgresDriverConfig(new DsnConnectionConfig('dsn'), encoding: 'LATIN1');

        /** @var PostgresDriverConfig $recovered */
        eval('$recovered = ' . \var_export($config, true) . ';');

        $this->assertSame('LATIN1', $config->encoding);
        $this->assertSame('LATIN1', $recovered->encoding);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidEncodings(): iterable
    {
        yield 'empty' => [''];
        yield 'quote' => ["UTF8'; DROP TABLE users; --"];
        yield 'space' => ['UTF 8'];
        yield 'semicolon' => ['UTF8;'];
        yield 'backslash' => ['UTF8\\'];
        yield 'newline' => ["UTF8\n"];
        yield 'leading digit' => ['8UTF'];
        yield 'too long' => [\str_repeat('A', 65)];
        yield 'non-ascii' => ['ÜTF8'];
    }

    /**
     * @dataProvider invalidEncodings
     */
    public function testAnEncodingThatCouldLeaveTheLiteralIsRefused(string $encoding): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Postgres client encoding');

        new PostgresDriverConfig(new DsnConnectionConfig('dsn'), encoding: $encoding);
    }
}
