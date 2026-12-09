<?php

declare(strict_types=1);

namespace Arcano\ORM\Parser;

use Arcano\Database\Injection\Parameter;

/**
 * Values of `date` and `time` columns: the calendar day or the time of day a
 * DateTimeInterface shows, kept as it is when the driver formats it.
 *
 * The driver converts every DateTimeInterface parameter to the zone of the connection
 * before formatting it, which moves the day of a date and the hour of a time. Anchoring
 * the same wall clock in that zone leaves the conversion nothing to change: the driver
 * writes and compares the value the application set, in the format it always used.
 *
 * @internal
 */
final class CalendarValue
{
    public const RULES = ['date', 'time'];

    /**
     * @param 'date'|'time' $rule
     */
    public static function anchor(string $rule, \DateTimeInterface $value, \DateTimeZone $zone): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value->format($rule === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s.u'), $zone);
    }

    /**
     * Anchors the DateTimeInterface values of a query argument: a value, a list (`in`,
     * `between`, operator arrays such as `['>=' => $value]`) or a Parameter holding one.
     * Anything else is returned unchanged.
     *
     * @param 'date'|'time' $rule
     */
    public static function anchorArgument(string $rule, mixed $value, \DateTimeZone $zone): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return self::anchor($rule, $value, $zone);
        }
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::anchorArgument($rule, $item, $zone);
            }

            return $value;
        }
        if ($value instanceof Parameter) {
            $inner = $value->getValue();
            $anchored = self::anchorArgument($rule, $inner, $zone);

            return $anchored === $inner ? $value : new Parameter($anchored, $value->getType());
        }

        return $value;
    }
}
