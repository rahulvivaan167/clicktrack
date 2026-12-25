<?php

declare(strict_types=1);

namespace Clicktrack\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Single source of "now" for the whole app, so tests can freeze and move time.
 * Everything is UTC; convert to a display zone only at the edges.
 */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', self::utc());
    }

    /** Current time as Unix milliseconds. */
    public static function nowMs(): int
    {
        return (int) self::now()->format('Uv');
    }

    public static function freeze(DateTimeImmutable|string|null $time): void
    {
        if ($time === null) {
            self::$frozen = null;
            return;
        }
        self::$frozen = is_string($time)
            ? new DateTimeImmutable($time, self::utc())
            : $time->setTimezone(self::utc());
    }

    public static function advance(int $seconds): void
    {
        self::$frozen = self::now()->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds');
    }

    public static function toDb(DateTimeImmutable $time): string
    {
        return $time->setTimezone(self::utc())->format('Y-m-d H:i:s');
    }

    public static function fromDb(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') return null;
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, self::utc());
        if ($dt instanceof DateTimeImmutable) return $dt;
        try {
            return new DateTimeImmutable($value, self::utc());
        } catch (\Exception) {
            return null;
        }
    }

    public static function utc(): DateTimeZone
    {
        static $utc = null;
        return $utc ??= new DateTimeZone('UTC');
    }
}
