<?php

declare(strict_types=1);

namespace Arcano\Migrations\Tests\Unit;

use Arcano\Migrations\Config\MigrationConfig;
use Arcano\Migrations\FileRepository;
use Arcano\Migrations\MigrationInterface;
use PHPUnit\Framework\TestCase;

/**
 * Migration file names are stamped in UTC, so the files run in the order they were created in,
 * whatever the time zone of the process that wrote them.
 */
final class FileRepositoryClockTest extends TestCase
{
    private string $timezone;
    private string $directory;

    protected function setUp(): void
    {
        $this->timezone = \date_default_timezone_get();
        $this->directory = \sys_get_temp_dir() . '/arcano-clock-' . \bin2hex(\random_bytes(6));
        \mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        \date_default_timezone_set($this->timezone);

        foreach (\glob($this->directory . '/*.php') ?: [] as $file) {
            \chmod($file, 0644);
            \unlink($file);
        }
        \rmdir($this->directory);
    }

    public static function timezones(): iterable
    {
        yield 'UTC' => ['UTC'];
        yield 'UTC+1/+2 (Europe/Berlin)' => ['Europe/Berlin'];
        yield 'UTC-3 (America/Sao_Paulo)' => ['America/Sao_Paulo'];
        yield 'UTC+14 (Pacific/Kiritimati)' => ['Pacific/Kiritimati'];
    }

    /**
     * @dataProvider timezones
     */
    public function testRegisteredMigrationIsStampedInUtc(string $timezone): void
    {
        \date_default_timezone_set($timezone);

        $before = \gmdate('Ymd.His');
        $filename = $this->repository()->registerMigration('create_permission_tables', $class = $this->className(), $this->body($class));
        $after = \gmdate('Ymd.His');

        $stamp = \explode('_', \basename($filename), 2)[0];
        $this->assertGreaterThanOrEqual($before, $stamp);
        $this->assertLessThanOrEqual($after, $stamp);
    }

    /**
     * A package publishes its tables, then the developer runs `pam make:migration` (which stamps
     * the file in UTC) to alter one of them. On a fresh database the published one has to run first.
     *
     * @dataProvider timezones
     */
    public function testPublishedMigrationRunsBeforeOneCreatedAfterIt(string $timezone): void
    {
        \date_default_timezone_set($timezone);
        $repository = $this->repository();

        $repository->registerMigration('create_permission_tables', $class = $this->className(), $this->body($class));
        // What the PAM CLI writes one second later: gmdate('Ymd.His'), chunk 0.
        $this->writeMigration(\gmdate('Ymd.His', \time() + 1) . '_0_add_label_to_roles.php');

        $this->assertSame(
            ['create_permission_tables', 'add_label_to_roles'],
            $this->names($repository->getMigrations()),
        );
    }

    /**
     * 2027-03-28 02:30 does not exist in Europe/Berlin (clocks jump from 02:00 to 03:00). Parsed as
     * local time it becomes 03:30, which must not move it behind a file stamped 03:10.
     */
    public function testOrderFollowsTheFileStampAcrossASkippedLocalHour(): void
    {
        \date_default_timezone_set('Europe/Berlin');

        $this->writeMigration('20270328.031000_0_second.php');
        $this->writeMigration('20270328.023000_0_first.php');

        $migrations = $this->repository()->getMigrations();

        $this->assertSame(['first', 'second'], $this->names($migrations));
        $this->assertSame('20270328.031000', $migrations[1]->getState()->getTimeCreated()->format('Ymd.His'));
    }

    private function repository(): FileRepository
    {
        return new FileRepository(new MigrationConfig(['directory' => $this->directory]));
    }

    /**
     * @return class-string
     */
    private function className(): string
    {
        return 'ClockTestMigration' . \bin2hex(\random_bytes(6));
    }

    private function body(string $class): string
    {
        return "<?php\n\nclass {$class} extends \\Arcano\\Migrations\\Migration\n{\n"
            . "    public function up(): void {}\n\n    public function down(): void {}\n}\n";
    }

    private function writeMigration(string $basename): void
    {
        \file_put_contents($this->directory . '/' . $basename, $this->body($this->className()));
    }

    /**
     * @param list<MigrationInterface> $migrations
     *
     * @return list<string>
     */
    private function names(array $migrations): array
    {
        return \array_map(static fn(MigrationInterface $m): string => $m->getState()->getName(), $migrations);
    }
}
