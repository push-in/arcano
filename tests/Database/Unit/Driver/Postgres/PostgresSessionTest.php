<?php

declare(strict_types=1);

namespace Arcano\Database\Tests\Unit\Driver\Postgres;

use Arcano\Database\Config\Postgres\DsnConnectionConfig;
use Arcano\Database\Config\PostgresDriverConfig;
use Arcano\Database\Driver\PDOInterface;
use Arcano\Database\Driver\Postgres\PostgresDriver;
use Arcano\Database\Tests\Stub\Driver\TestPDO;
use PHPUnit\Framework\TestCase;

/** What a new Postgres connection is told before the first query. */
final class PostgresSessionTest extends TestCase
{
    public function testANewConnectionUsesUtf8AndTheSearchPathByDefault(): void
    {
        $statements = SessionRecordingDriver::statementsFor(new PostgresDriverConfig(
            new DsnConnectionConfig('dsn'),
            schema: ['public', 'tenant'],
        ));

        $this->assertSame(["SET NAMES 'UTF-8'", 'SET search_path TO "public", "tenant"'], $statements);
    }

    public function testANewConnectionUsesTheConfiguredEncoding(): void
    {
        $statements = SessionRecordingDriver::statementsFor(new PostgresDriverConfig(
            new DsnConnectionConfig('dsn'),
            encoding: 'WIN1252',
        ));

        $this->assertSame("SET NAMES 'WIN1252'", $statements[0]);
    }

    public function testAnEncodingChangedAfterValidationIsStillRefused(): void
    {
        $config = new PostgresDriverConfig(new DsnConnectionConfig('dsn'));
        $config->encoding = "UTF8'; SET ROLE admin; --";

        $this->expectException(\InvalidArgumentException::class);

        SessionRecordingDriver::statementsFor($config);
    }
}

final class SessionRecordingDriver extends PostgresDriver
{
    /** @return list<string> */
    public static function statementsFor(PostgresDriverConfig $config): array
    {
        $exceptions = 0;
        $pdo = new class (new \PDO('sqlite::memory:'), $exceptions, null) extends TestPDO {
            /** @var list<string> */
            public array $statements = [];

            public function exec(string $statement): int|false
            {
                $this->statements[] = $statement;

                return 0;
            }
        };
        self::create($config)->configureSession($pdo);

        return $pdo->statements;
    }

    protected function configureSession(\PDO|PDOInterface $pdo): void
    {
        parent::configureSession($pdo);
    }
}
