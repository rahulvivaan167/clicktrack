<?php

declare(strict_types=1);

namespace Clicktrack;

final class Config
{
    private static array $items = [];

    public static function load(string $configPath): void
    {
        foreach (glob(rtrim($configPath, '/\\') . '/*.php') ?: [] as $file) {
            self::$items[pathinfo($file, PATHINFO_FILENAME)] = require $file;
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) return $default;
            $value = $value[$segment];
        }
        return $value;
    }

    /** Override a value at runtime (used by tests and instance settings). */
    public static function set(string $key, mixed $value): void
    {
        $cursor =& self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) $cursor[$segment] = [];
            $cursor =& $cursor[$segment];
        }
        $cursor = $value;
    }
}
