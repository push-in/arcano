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
 * in the value's own zone and whatever the zone of the connection (UTC here), in the
 * format the driver always wrote. The ORM's where compares them the same way. A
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

    /**
     * @dataProvider zones
     */
    public function testWhereFindsTheStoredDay(string $zone): void
    {
        \date_default_timezone_set($zone);
        $id = $this->store(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('09:15:20'));
        $this->store(new \DateTimeImmutable('2026-12-03'), new \DateTimeImmutable('18:00:00'));
        $this->orm = $this->orm->withHeap(new Heap());

        $day = new \DateTimeImmutable('2026-12-01');
        $found = [
            'equal' => $this->select()->where('day', $day),
            'equal, late evening' => $this->select()->where('day', new \DateTimeImmutable('2026-12-01 22:30')),
            'from' => $this->select()->where('day', '>=', $day)->where('day', '<', new \DateTimeImmutable('2026-12-02')),
            'between' => $this->select()->where('day', 'between', new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-12-02')),
            'in' => $this->select()->where('day', 'in', [$day, new \DateTimeImmutable('2026-11-30')]),
            'array' => $this->select()->where(['day' => $day]),
            'array with operator' => $this->select()->where(['day' => ['<=' => $day]]),
            'array with or' => $this->select()->where(['@or' => [['day' => $day], ['day' => new \DateTimeImmutable('2026-11-29')]]]),
            'time of day' => $this->select()->where('opens', $this->event($id)->opens),
        ];
        foreach ($found as $form => $select) {
            $this->assertSame([$id], \array_map(static fn(CalendarEvent $event): int => (int) $event->id, $select->fetchAll()), $form);
        }
    }

    /**
     * A `Y-m-d` string compares with the column itself, so it finds the day where the
     * column has a date type. SQLite keeps the text the driver wrote, `Y-m-d H:i:s`.
     *
     * @dataProvider zones
     */
    public function testWhereByStringFindsTheDayInADateColumn(string $zone): void
    {
        if (static::DRIVER === 'sqlite') {
            $this->markTestSkipped('SQLite stores the date as the text `Y-m-d H:i:s`.');
        }
        \date_default_timezone_set($zone);
        $id = $this->store(new \DateTimeImmutable('2026-12-01 22:30'), null);

        $this->assertSame([$id], \array_map(
            static fn(CalendarEvent $event): int => (int) $event->id,
            $this->select()->where('day', '2026-12-01')->fetchAll(),
        ));
    }

    /**
     * In the zone of the connection nothing moves, so the ORM writes the bytes the driver
     * wrote before the calendar rules existed.
     */
    public function testTheStoredFormatDoesNotChange(): void
    {
        \date_default_timezone_set('UTC');
        $day = new \DateTimeImmutable('2026-12-01');
        $opens = new \DateTimeImmutable('2026-12-01 09:15:20');
        $id = $this->store($day, $opens);
        $this->getDatabase()->insert('calendar_event')->values(['day' => $day, 'opens' => $opens])->run();

        $rows = $this->getDatabase()->select('day', 'opens')->from('calendar_event')->orderBy('id')->fetchAll();
        $this->assertCount(2, $rows);
        $this->assertSame([$rows[1]['day'], $rows[1]['opens']], [$rows[0]['day'], $rows[0]['opens']]);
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

    private function select(): Select
    {
        return new Select($this->orm, CalendarEvent::class);
    }

    private function event(int $id): CalendarEvent
    {
        return $this->select()->wherePK($id)->fetchOne();
    }

    /**
     * The day and the time of day in the raw `day` and `opens` columns. A date type returns
     * `Y-m-d`, SQLite the text `Y-m-d H:i:s` the driver wrote; a time type returns `H:i:s`
     * (SQL Server with fractional digits), SQLite `Y-m-d H:i:s` again.
     *
     * @return array{string, string}
     */
    private function stored(int $id): array
    {
        $row = $this->getDatabase()->select('day', 'opens')->from('calendar_event')->where('id', $id)->fetchAll()[0];
        \preg_match('/\d{2}:\d{2}:\d{2}/', (string) $row['opens'], $time);

        return [\substr((string) $row['day'], 0, 10), $time[0] ?? ''];
    }
}
