<?php

declare(strict_types=1);

namespace Arcano\ORM\Tests\Functional\Driver\SQLite\Typecast;

// phpcs:ignore
use Arcano\ORM\Tests\Functional\Driver\Common\Typecast\CalendarValuesTest as CommonClass;

/**
 * @group driver
 * @group driver-sqlite
 */
class CalendarValuesTest extends CommonClass
{
    public const DRIVER = 'sqlite';
}
