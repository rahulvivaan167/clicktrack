<?php

declare(strict_types=1);

/*
 * Small helpers used by the view templates.
 */

use Clicktrack\Security\Csrf;

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): string
    {
        return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
    }
}

if (!function_exists('status_pill')) {
    function status_pill(string $status): string
    {
        $labels = ['up' => 'Up', 'down' => 'Down', 'late' => 'Late', 'new' => 'New', 'paused' => 'Paused'];
        return '<span class="pill pill-' . e($status) . '"><i></i>' . e($labels[$status] ?? ucfirst($status)) . '</span>';
    }
}

if (!function_exists('ping_dots')) {
    /** A row of dots, one per recent ping: green success, red fail, grey start. */
    function ping_dots(array $pings, int $slots = 20): string
    {
        $html = '<span class="dots" aria-label="Recent pings">';
        $pad = max(0, $slots - count($pings));
        for ($i = 0; $i < $pad; $i++) $html .= '<i class="dot dot-empty"></i>';
        foreach (array_slice($pings, -$slots) as $ping) {
            $kind = (string) $ping['kind'];
            $title = ucfirst($kind) . ' · ' . local_time((string) $ping['received_at'], 'M j H:i');
            if ($ping['exit_code'] !== null) $title .= ' · exit ' . (int) $ping['exit_code'];
            $html .= '<i class="dot dot-' . e($kind) . '" title="' . e($title) . '"></i>';
        }
        return $html . '</span>';
    }
}

if (!function_exists('field_error')) {
    function field_error(array $errors, string $field): string
    {
        return isset($errors[$field]) ? '<span class="field-error">' . e($errors[$field]) . '</span>' : '';
    }
}

if (!function_exists('selected')) {
    function selected(mixed $a, mixed $b): string
    {
        return (string) $a === (string) $b ? ' selected' : '';
    }
}

if (!function_exists('checked')) {
    function checked(bool $value): string
    {
        return $value ? ' checked' : '';
    }
}

if (!function_exists('kind_label')) {
    function kind_label(array $ping): string
    {
        return match ((string) $ping['kind']) {
            'success' => 'Success',
            'fail' => 'Failure',
            'start' => 'Started',
            'log' => 'Log',
            default => ucfirst((string) $ping['kind']),
        };
    }
}

if (!function_exists('timezone_options')) {
    /** @return string[] all time zone names, UTC first */
    function timezone_options(): array
    {
        $zones = DateTimeZone::listIdentifiers();
        return array_values(array_unique(array_merge(['UTC'], $zones)));
    }
}

if (!function_exists('query_with')) {
    /** Current query string with some values replaced; nulls remove a key. */
    function query_with(array $changes): string
    {
        $query = array_merge($_GET, $changes);
        $query = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');
        return $query ? '?' . http_build_query($query) : '?';
    }
}
