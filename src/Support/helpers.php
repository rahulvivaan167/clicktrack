<?php

declare(strict_types=1);

use Clicktrack\Config;
use Clicktrack\Support\Clock;

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $base = dirname(__DIR__, 2);
        return $path === '' ? $base : $base . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') return $default;
        return $value;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        return filter_var(env($key, $default ? 'true' : 'false'), FILTER_VALIDATE_BOOL);
    }
}

if (!function_exists('env_int')) {
    function env_int(string $key, int $default): int
    {
        $value = env($key, (string) $default);
        return is_numeric($value) ? (int) $value : $default;
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('now')) {
    /** Current UTC time in database format. */
    function now(): string
    {
        return Clock::toDb(Clock::now());
    }
}

if (!function_exists('app_url')) {
    function app_url(string $path = ''): string
    {
        return rtrim((string) config('app.url', 'http://localhost:8080'), '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('json_encode_safe')) {
    function json_encode_safe(mixed $value, int $flags = 0): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | $flags);
        } catch (JsonException) {
            return '{}';
        }
    }
}

if (!function_exists('json_decode_array')) {
    function json_decode_array(?string $value, array $default = []): array
    {
        if ($value === null || trim($value) === '') return $default;
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : $default;
        } catch (JsonException) {
            return $default;
        }
    }
}

if (!function_exists('to_utf8')) {
    /** Make arbitrary bytes safe to store and display as UTF-8. */
    function to_utf8(string $value): string
    {
        if (preg_match('//u', $value)) return $value;
        if (function_exists('mb_convert_encoding')) {
            return (string) mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }
        return (string) preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $value);
    }
}

if (!function_exists('truncate_bytes')) {
    /** Cut a UTF-8 string to at most $bytes bytes without splitting a character. */
    function truncate_bytes(string $value, int $bytes): string
    {
        if (strlen($value) <= $bytes) return $value;
        $cut = substr($value, 0, max(0, $bytes));
        while ($cut !== '' && !preg_match('//u', $cut)) $cut = substr($cut, 0, -1);
        return $cut;
    }
}

if (!function_exists('mb_substr_safe')) {
    /** First $chars characters, using mbstring when available. */
    function mb_substr_safe(string $value, int $chars): string
    {
        if (function_exists('mb_substr')) return mb_substr($value, 0, $chars, 'UTF-8');
        return truncate_bytes($value, $chars);
    }
}

if (!function_exists('local_time')) {
    /** Format a UTC database timestamp in the display time zone. */
    function local_time(?string $utc, string $format = 'M j, Y H:i', ?string $timezone = null): string
    {
        if ($utc === null || $utc === '') return '—';
        $dt = Clock::fromDb($utc);
        if (!$dt) return '—';
        $tz = $timezone ?: (string) config('app.timezone', 'UTC');
        try {
            return $dt->setTimezone(new DateTimeZone($tz))->format($format);
        } catch (Throwable) {
            return $dt->format($format) . ' UTC';
        }
    }
}

if (!function_exists('iso_time')) {
    function iso_time(?string $utc): ?string
    {
        if ($utc === null || $utc === '') return null;
        $dt = Clock::fromDb($utc);
        return $dt ? $dt->format('Y-m-d\TH:i:s\Z') : null;
    }
}

if (!function_exists('human_duration')) {
    /** 90 -> "1 min 30 sec", 7200 -> "2 hours". */
    function human_duration(int $seconds, int $parts = 2): string
    {
        $seconds = max(0, $seconds);
        if ($seconds === 0) return '0 sec';
        $units = [['day', 86400], ['hour', 3600], ['min', 60], ['sec', 1]];
        $out = [];
        foreach ($units as [$name, $size]) {
            if ($seconds >= $size) {
                $n = intdiv($seconds, $size);
                $seconds -= $n * $size;
                $label = $name === 'min' || $name === 'sec' ? $name : $name . ($n === 1 ? '' : 's');
                $out[] = $n . ' ' . $label;
                if (count($out) >= $parts) break;
            }
        }
        return implode(' ', $out);
    }
}

if (!function_exists('human_ms')) {
    function human_ms(?int $ms): string
    {
        if ($ms === null) return '—';
        if ($ms < 1000) return $ms . ' ms';
        if ($ms < 60000) return rtrim(rtrim(number_format($ms / 1000, 1), '0'), '.') . ' s';
        return human_duration(intdiv($ms, 1000));
    }
}

if (!function_exists('time_ago')) {
    /** "3 min ago" / "in 2 hours" for a UTC database timestamp. */
    function time_ago(?string $utc): string
    {
        if ($utc === null || $utc === '') return 'never';
        $dt = Clock::fromDb($utc);
        if (!$dt) return 'never';
        $diff = Clock::now()->getTimestamp() - $dt->getTimestamp();
        if (abs($diff) < 10) return 'just now';
        $text = human_duration(abs($diff), 1);
        return $diff >= 0 ? $text . ' ago' : 'in ' . $text;
    }
}

if (!function_exists('slugify')) {
    function slugify(string $value): string
    {
        $value = strtolower(trim($value));
        $value = (string) preg_replace('/[^a-z0-9]+/', '-', $value);
        $value = trim($value, '-');
        return $value === '' ? 'check' : substr($value, 0, 80);
    }
}

if (!function_exists('parse_tags')) {
    /** "Backups, nightly db" -> ["backups", "nightly", "db"] */
    function parse_tags(string $value): array
    {
        $tags = preg_split('/[\s,]+/', strtolower($value)) ?: [];
        $tags = array_map(static fn (string $t): string => (string) preg_replace('/[^a-z0-9._-]/', '', $t), $tags);
        return array_values(array_slice(array_unique(array_filter($tags, static fn (string $t): bool => $t !== '')), 0, 10));
    }
}
