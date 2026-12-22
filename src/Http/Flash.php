<?php

declare(strict_types=1);

namespace Clicktrack\Http;

final class Flash
{
    public static function set(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** Store a one-time value (e.g. a newly created API key shown once). */
    public static function put(string $key, mixed $value): void
    {
        $_SESSION['_flash_data'][$key] = $value;
    }

    public static function pull(): array
    {
        $items = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($items) ? $items : [];
    }

    public static function take(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION['_flash_data'][$key] ?? $default;
        unset($_SESSION['_flash_data'][$key]);
        return $value;
    }

    /** Old form input, for re-filling a form after a validation error. */
    public static function old(array $input): void
    {
        unset($input['_token'], $input['password']);
        $_SESSION['_old'] = $input;
    }

    public static function pullOld(): array
    {
        $old = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
        return is_array($old) ? $old : [];
    }
}
