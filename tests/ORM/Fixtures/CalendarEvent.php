<?php

// phpcs:ignoreFile
declare(strict_types=1);

namespace Arcano\ORM\Tests\Fixtures;

/** A date, a time of day and an instant (CalendarValuesTest). */
class CalendarEvent
{
    public ?int $id = null;
    public ?\DateTimeImmutable $day = null;
    public ?\DateTimeImmutable $opens = null;
    public ?\DateTimeImmutable $starts = null;
}
