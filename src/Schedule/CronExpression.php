<?php

declare(strict_types=1);

namespace Clicktrack\Schedule;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

/**
 * Standard 5-field cron expression: minute hour day-of-month month day-of-week.
 *
 * Supports *, ?, lists (1,2,5), ranges (1-5), steps (*\/15, 0-30/5, 10/20),
 * month and weekday names (JAN, MON), Sunday as 0 or 7, and the macros
 * @yearly @annually @monthly @weekly @daily @midnight @hourly.
 *
 * As in Vixie cron, when both day-of-month and day-of-week are restricted,
 * a day matches if EITHER field matches.
 */
final class CronExpression
{
    private const MACROS = [
        '@yearly' => '0 0 1 1 *',
        '@annually' => '0 0 1 1 *',
        '@monthly' => '0 0 1 * *',
        '@weekly' => '0 0 * * 0',
        '@daily' => '0 0 * * *',
        '@midnight' => '0 0 * * *',
        '@hourly' => '0 * * * *',
    ];

    private const MONTHS = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12];
    private const DAYS = ['SUN' => 0, 'MON' => 1, 'TUE' => 2, 'WED' => 3, 'THU' => 4, 'FRI' => 5, 'SAT' => 6];

    public readonly string $expression;

    /** @var array<int,true> */
    private array $minutes;
    /** @var array<int,true> */
    private array $hours;
    /** @var array<int,true> */
    private array $days;
    /** @var array<int,true> */
    private array $months;
    /** @var array<int,true> */
    private array $weekdays;
    private bool $domRestricted;
    private bool $dowRestricted;

    public function __construct(string $expression)
    {
        $expression = trim((string) preg_replace('/\s+/', ' ', $expression));
        $this->expression = $expression;
        $expanded = self::MACROS[strtolower($expression)] ?? $expression;
        $fields = explode(' ', $expanded);
        if (count($fields) !== 5) {
            throw new InvalidArgumentException('A cron expression needs 5 fields: minute hour day-of-month month day-of-week.');
        }
        [$min, $hour, $dom, $month, $dow] = $fields;
        $this->minutes = $this->parseField($min, 0, 59, [], 'minute');
        $this->hours = $this->parseField($hour, 0, 23, [], 'hour');
        $this->days = $this->parseField($dom, 1, 31, [], 'day-of-month');
        $this->months = $this->parseField($month, 1, 12, self::MONTHS, 'month');
        $weekdays = $this->parseField($dow, 0, 7, self::DAYS, 'day-of-week');
        if (isset($weekdays[7])) {
            unset($weekdays[7]);
            $weekdays[0] = true;
        }
        $this->weekdays = $weekdays;
        $this->domRestricted = !str_starts_with($dom, '*') && $dom !== '?';
        $this->dowRestricted = !str_starts_with($dow, '*') && $dow !== '?';
    }

    public static function validate(string $expression): ?string
    {
        try {
            $cron = new self($expression);
            $cron->next(new DateTimeImmutable('2000-01-01 00:00:00', new DateTimeZone('UTC')));
            return null;
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        } catch (RuntimeException) {
            return 'This expression never matches a real date.';
        }
    }

    public static function isValid(string $expression): bool
    {
        return self::validate($expression) === null;
    }

    /** First matching time strictly after $after, returned in UTC. */
    public function next(DateTimeImmutable $after, DateTimeZone|string $timezone = 'UTC'): DateTimeImmutable
    {
        $tz = $timezone instanceof DateTimeZone ? $timezone : new DateTimeZone($timezone);
        $t = $after->setTimezone($tz);
        $t = $t->setTime((int) $t->format('G'), (int) $t->format('i'), 0)->modify('+1 minute');

        for ($guard = 0; $guard < 50000; $guard++) {
            $year = (int) $t->format('Y');
            $month = (int) $t->format('n');
            $day = (int) $t->format('j');
            $hour = (int) $t->format('G');
            $minute = (int) $t->format('i');

            if ($year > (int) $after->format('Y') + 10) break;

            if (!isset($this->months[$month])) {
                $t = $t->setDate($year, $month + 1, 1)->setTime(0, 0);
                continue;
            }
            if (!$this->dayMatches($t)) {
                $t = $t->setDate($year, $month, $day + 1)->setTime(0, 0);
                continue;
            }
            if (!isset($this->hours[$hour])) {
                $nextHour = $this->nextInSet($this->hours, $hour);
                $t = $nextHour === null
                    ? $t->setDate($year, $month, $day + 1)->setTime(0, 0)
                    : $t->setTime($nextHour, 0);
                continue;
            }
            if (!isset($this->minutes[$minute])) {
                $nextMinute = $this->nextInSet($this->minutes, $minute);
                $t = $nextMinute === null ? $t->setTime($hour + 1, 0) : $t->setTime($hour, $nextMinute);
                continue;
            }
            return $t->setTimezone(new DateTimeZone('UTC'));
        }
        throw new RuntimeException('No matching time found for cron expression "' . $this->expression . '".');
    }

    /** @return DateTimeImmutable[] the next $count run times (UTC) */
    public function nextRuns(DateTimeImmutable $after, int $count, DateTimeZone|string $timezone = 'UTC'): array
    {
        $out = [];
        $cursor = $after;
        for ($i = 0; $i < $count; $i++) {
            $cursor = $this->next($cursor, $timezone);
            $out[] = $cursor;
        }
        return $out;
    }

    public function matches(DateTimeImmutable $time, DateTimeZone|string $timezone = 'UTC'): bool
    {
        $tz = $timezone instanceof DateTimeZone ? $timezone : new DateTimeZone($timezone);
        $t = $time->setTimezone($tz);
        return isset($this->months[(int) $t->format('n')])
            && $this->dayMatches($t)
            && isset($this->hours[(int) $t->format('G')])
            && isset($this->minutes[(int) $t->format('i')]);
    }

    private function dayMatches(DateTimeImmutable $t): bool
    {
        $domOk = isset($this->days[(int) $t->format('j')]);
        $dowOk = isset($this->weekdays[(int) $t->format('w')]);
        if ($this->domRestricted && $this->dowRestricted) return $domOk || $dowOk;
        return $domOk && $dowOk;
    }

    /** Smallest value in $set greater than $current, or null. */
    private function nextInSet(array $set, int $current): ?int
    {
        $best = null;
        foreach ($set as $value => $_) {
            if ($value > $current && ($best === null || $value < $best)) $best = $value;
        }
        return $best;
    }

    /** @return array<int,true> */
    private function parseField(string $field, int $min, int $max, array $names, string $label): array
    {
        if ($field === '') throw new InvalidArgumentException("The {$label} field is empty.");
        $values = [];
        foreach (explode(',', $field) as $part) {
            if ($part === '') throw new InvalidArgumentException("The {$label} field has an empty list item.");
            $step = 1;
            if (str_contains($part, '/')) {
                [$part, $stepText] = explode('/', $part, 2);
                if (!ctype_digit($stepText) || (int) $stepText < 1) {
                    throw new InvalidArgumentException("Invalid step \"/{$stepText}\" in the {$label} field.");
                }
                $step = (int) $stepText;
                $hasStep = true;
            } else {
                $hasStep = false;
            }

            if ($part === '*' || $part === '?') {
                [$start, $end] = [$min, $max];
            } elseif (str_contains($part, '-')) {
                [$a, $b] = explode('-', $part, 2);
                $start = $this->value($a, $min, $max, $names, $label);
                $end = $this->value($b, $min, $max, $names, $label);
                if ($start > $end) throw new InvalidArgumentException("Range {$part} in the {$label} field runs backwards.");
            } else {
                $start = $this->value($part, $min, $max, $names, $label);
                $end = $hasStep ? $max : $start;
            }

            for ($v = $start; $v <= $end; $v += $step) $values[$v] = true;
        }
        return $values;
    }

    private function value(string $text, int $min, int $max, array $names, string $label): int
    {
        $upper = strtoupper($text);
        if (isset($names[$upper])) return $names[$upper];
        if (!ctype_digit($text)) throw new InvalidArgumentException("\"{$text}\" is not valid in the {$label} field.");
        $value = (int) $text;
        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException("{$value} is out of range for the {$label} field ({$min}-{$max}).");
        }
        return $value;
    }
}
