<?php

declare(strict_types=1);

namespace Clicktrack\Schedule;

use DateTimeImmutable;
use DateTimeZone;

/** Works out when a check's next ping is due, and describes schedules for people. */
final class Schedule
{
    public const MIN_INTERVAL = 60;
    public const MAX_INTERVAL = 365 * 86400;
    public const MIN_GRACE = 60;
    public const MAX_GRACE = 30 * 86400;

    /**
     * Next deadline after a ping received at $from.
     *
     * For cron schedules a ping that arrives a little *before* the scheduled
     * minute (clock skew, a fast job) counts for that tick, so the next deadline
     * is the tick after it. The tolerance is half the gap between ticks, capped at 60s.
     */
    public static function nextDue(array $check, DateTimeImmutable $from): DateTimeImmutable
    {
        if (($check['schedule_kind'] ?? 'interval') === 'cron') {
            $cron = new CronExpression((string) $check['cron_expression']);
            $tz = self::timezone((string) ($check['timezone'] ?? 'UTC'));
            $first = $cron->next($from, $tz);
            $second = $cron->next($first, $tz);
            $tolerance = min(60, intdiv($second->getTimestamp() - $first->getTimestamp(), 2));
            return ($first->getTimestamp() - $from->getTimestamp()) < $tolerance ? $second : $first;
        }
        $interval = max(self::MIN_INTERVAL, (int) ($check['interval_seconds'] ?? 86400));
        return $from->modify('+' . $interval . ' seconds');
    }

    /** "Every 5 min" or "0 2 * * * (Asia/Kolkata)". */
    public static function describe(array $check): string
    {
        if (($check['schedule_kind'] ?? 'interval') === 'cron') {
            $tz = (string) ($check['timezone'] ?? 'UTC');
            return trim((string) $check['cron_expression']) . ($tz !== 'UTC' ? ' (' . $tz . ')' : ' (UTC)');
        }
        return 'Every ' . human_duration((int) ($check['interval_seconds'] ?? 0));
    }

    /** @return DateTimeImmutable[] upcoming expected runs, for previews */
    public static function upcoming(array $check, DateTimeImmutable $from, int $count = 5): array
    {
        if (($check['schedule_kind'] ?? 'interval') === 'cron') {
            return (new CronExpression((string) $check['cron_expression']))
                ->nextRuns($from, $count, self::timezone((string) ($check['timezone'] ?? 'UTC')));
        }
        $out = [];
        $cursor = $from;
        for ($i = 0; $i < $count; $i++) $out[] = $cursor = self::nextDue($check, $cursor);
        return $out;
    }

    public static function timezone(string $name): DateTimeZone
    {
        try {
            return new DateTimeZone($name !== '' ? $name : 'UTC');
        } catch (\Exception) {
            return new DateTimeZone('UTC');
        }
    }

    public static function isValidTimezone(string $name): bool
    {
        return in_array($name, DateTimeZone::listIdentifiers(), true) || $name === 'UTC';
    }
}
