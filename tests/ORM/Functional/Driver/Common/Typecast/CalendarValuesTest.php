<?php

declare(strict_types=1);

namespace Arcano\ORM\Tests\Functional\Driver\Common\Typecast;

use Arcano\ORM\Heap\Heap;
use Arcano\ORM\Mapper\Mapper;
use Arcano\ORM\Schema;
use Arcano\ORM\SchemaInterface;
use Arcano\ORM\Select;
use Arcano\ORM\Tests\Fixtures\CalendarEvent;
use Arcano\ORM\Tests\Functional\Driver\Common\BaseTest;
use Arcano\ORM\Tests\Traits\TableTrait;
use Arcano\ORM\Transaction;

/**
 * A `date` column stores the day the value shows and a `time` column the time of day,
 * in the value's own zone and whatever the zone of the connection (UTC here). A
 * `datetime` column still stores the instant, converted to the zone of the connection.
 */
abstract class CalendarValuesTest extends BaseTest
{
    use TableTrait;

    private string $processZone;

    public static function zones(): iterable
    {
        yield 'east of UTC' => ['Asia/Tokyo'];
        yield 'west of UTC' => ['America/Sao_Paulo'];
        yield 'UTC' => ['UTC'];
    }

    /**
     * @dataProvider zones
     */
    public function testDatesAndTimesAreStoredAsTheyRead(string $zone): void
    {
        \date_default_timezone_set($zone);

        $midnight = $this->store(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('09:15:20'));
        // 22:30 is the next day in UTC for Sao Paulo; midnight is the previous one for Tokyo.
        $evening = $this->store(new \DateTimeImmutable('2026-12-01 22:30'), new \DateTimeImmutable('2026-12-01 22:30:05'));

        $this->assertSame(['2026-12-01', '09:15:20'], $this->stored($midnight));
        $this->assertSame(['2026-12-01', '22:30:05'], $this->stored($evening));
    }

    /**
     * @dataProvider zones
     */
    public function testReadingAndSavingKeepsTheDay(string $zone): void
    {
        \date_default_timezone_set($zone);
        $id = $this->store(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('09:15:20'));

        $this->orm = $this->orm->withHeap(new Heap());
        $event = (new Select($this->orm, CalendarEvent::class))->wherePK($id)->fetchOne();
        $this->assertSame('2026-12-01', $event->day->format('Y-m-d'));
        $this->assertSame('09:15:20', $event->opens->format('H:i:s'));

        $this->captureWriteQueries();
        (new Transaction($this->orm))->persist($event)->run();
        $this->assertNumWrites(0);

        // The day assigned again in the application zone, as a form would do it.
        $event->day = new \DateTimeImmutable($event->day->format('Y-m-d'));
        (new Transaction($this->orm))->persist($event)->run();
        $this->assertSame(['2026-12-01', '09:15:20'], $this->stored($id));
    }

    public function testDatetimeStillStoresTheInstant(): void
    {
        \date_default_timezone_set('America/Sao_Paulo');
        $id = $this->store(null, null, new \DateTimeImmutable('2026-12-01 22:30:00'));

        $row = $this->getDatabase()->select('starts')->from('calendar_event')->where('id', $id)->fetchAll()[0];
        $this->assertSame('2026-12-02 01:30:00', \substr(\str_replace('T', ' ', (string) $row['starts']), 0, 19));
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->processZone = \date_default_timezone_get();

        $this->makeTable('calendar_event', [
            'id' => 'primary',
            'day' => 'date,nullable',
            'opens' => 'time,nullable',
            'starts' => 'datetime,nullable',
        ]);

        $this->orm = $this->withSchema(new Schema([
            CalendarEvent::class => [
                SchemaInterface::ROLE => 'calendar_event',
                SchemaInterface::MAPPER => Mapper::class,
                SchemaInterface::DATABASE => 'default',
                SchemaInterface::TABLE => 'calendar_event',
                SchemaInterface::PRIMARY_KEY => 'id',
                SchemaInterface::COLUMNS => ['id', 'day', 'opens', 'starts'],
                SchemaInterface::TYPECAST => [
                    'id' => 'int',
                    'day' => 'date',
                    'opens' => 'time',
                    'starts' => 'datetime',
                ],
                SchemaInterface::SCHEMA => [],
                SchemaInterface::RELATIONS => [],
            ],
        ]));
    }

    public function tearDown(): void
    {
        \date_default_timezone_set($this->processZone);
        parent::tearDown();
    }

    private function store(?\DateTimeImmutable $day, ?\DateTimeImmutable $opens, ?\DateTimeImmutable $starts = null): int
    {
        $event = new CalendarEvent();
        $event->day = $day;
        $event->opens = $opens;
        $event->starts = $starts;
        (new Transaction($this->orm))->persist($event)->run();

        return (int) $event->id;
    }

    /**
     * The raw `day` and `opens` columns: `Y-m-d` and `H:i:s` (SQL Server returns `time(7)`
     * with fractional digits, SQLite the stored text).
     *
     * @return array{string, string}
     */
    private function stored(int $id): array
    {
        $row = $this->getDatabase()->select('day', 'opens')->from('calendar_event')->where('id', $id)->fetchAll()[0];

        return [\substr((string) $row['day'], 0, 10), \substr((string) $row['opens'], 0, 8)];
    }
}
