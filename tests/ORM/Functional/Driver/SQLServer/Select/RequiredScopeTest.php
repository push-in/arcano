<?php

declare(strict_types=1);

namespace Arcano\ORM\Tests\Functional\Driver\SQLServer\Select;

// phpcs:ignore
use Arcano\ORM\Tests\Functional\Driver\Common\Select\RequiredScopeTest as CommonClass;

/**
 * @group driver
 * @group driver-sqlserver
 */
class RequiredScopeTest extends CommonClass
{
    public const DRIVER = 'sqlserver';
}
