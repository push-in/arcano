<?php

declare(strict_types=1);

namespace Arcano\Database\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * docker-compose.yml starts the server suites' databases locally; it must
 * match the services the CI starts (image, environment and port of each)
 * and publish them on loopback only.
 */
final class ComposeServicesTest extends TestCase
{
    public function testComposeStartsTheSameDatabasesAsTheCi(): void
    {
        $root = \dirname(__DIR__, 3);
        $ci = self::services((string) \file_get_contents($root . '/.github/workflows/ci.yml'), '    services:', 6);
        $compose = self::services((string) \file_get_contents($root . '/docker-compose.yml'), 'services:', 2);

        self::assertSame(['mysql', 'postgres', 'sqlserver'], \array_keys($ci));
        foreach ($ci as $name => $service) {
            self::assertArrayHasKey($name, $compose);
            self::assertSame($service['image'], $compose[$name]['image'], "{$name} image");
            // Published on loopback only: the test credentials are public, and
            // Docker bypasses the host firewall for published ports.
            self::assertStringStartsWith("['127.0.0.1:", $compose[$name]['ports'], "{$name} binds to loopback");
            self::assertSame($service['ports'], \str_replace("'127.0.0.1:", "'", $compose[$name]['ports']), "{$name} ports");
            self::assertSame($service['environment'], $compose[$name]['environment'], "{$name} environment");
        }
    }

    /**
     * @return array<string, array{image: string, ports: string, environment: array<string, string>}>
     */
    private static function services(string $yaml, string $start, int $indent): array
    {
        $lines = \explode("\n", $yaml);
        $at = \array_search($start, $lines, true);
        self::assertIsInt($at, "no {$start} block");
        $services = [];
        $current = null;
        $inEnvironment = false;
        foreach (\array_slice($lines, $at + 1) as $line) {
            if (\trim($line) === '' || \str_starts_with(\trim($line), '#')) {
                continue;
            }
            $depth = \strlen($line) - \strlen(\ltrim($line));
            if ($depth < $indent) {
                break;
            }
            $line = \trim($line);
            if ($depth === $indent) {
                $current = \rtrim($line, ':');
                $services[$current] = ['image' => '', 'ports' => '', 'environment' => []];
                continue;
            }
            \assert($current !== null);
            if ($depth === $indent + 2) {
                $inEnvironment = $line === 'env:' || $line === 'environment:';
                if (\str_starts_with($line, 'image: ')) {
                    $image = \substr($line, 7);
                    // CI: ${{ matrix.suite == 'mysql' && 'mysql:8.0' || '' }}
                    if (\preg_match("/&& '([^']+)' \\|\\|/", $image, $match) === 1) {
                        $image = $match[1];
                    }
                    $services[$current]['image'] = $image;
                } elseif (\str_starts_with($line, 'ports: ')) {
                    $services[$current]['ports'] = \substr($line, 7);
                }
                continue;
            }
            if ($inEnvironment && $depth === $indent + 4) {
                [$key, $value] = \explode(': ', $line, 2);
                $services[$current]['environment'][$key] = \trim($value, "'\"");
            }
        }
        foreach ($services as &$service) {
            \ksort($service['environment']);
        }

        return $services;
    }
}
