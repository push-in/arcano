<?php

declare(strict_types=1);

namespace Arcano\ORM\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** examples/sqlite-quickstart.php is what the README links to: it has to keep running. */
final class SqliteQuickstartExampleTest extends TestCase
{
    public function testTheQuickstartSavesAnAuthorAndLoadsItWithItsPosts(): void
    {
        $script = \dirname(__DIR__, 3) . '/examples/sqlite-quickstart.php';
        $process = \proc_open(
            [\PHP_BINARY, $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $stdout = (string) \stream_get_contents($pipes[1]);
        $stderr = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        self::assertSame(0, \proc_close($process), $stderr);
        self::assertSame(
            "Author #1 Ada has 2 posts:\n- Notes on the Analytical Engine\n- Sketch of the Engine\n",
            $stdout,
        );
    }
}
