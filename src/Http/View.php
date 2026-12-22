<?php

declare(strict_types=1);

namespace Clicktrack\Http;

use RuntimeException;

final class View
{
    public static function render(string $view, array $data = [], ?string $layout = 'app'): string
    {
        $content = self::partial($view, $data);
        if ($layout === null || $layout === '') return $content;
        return self::partial('layouts.' . $layout, $data + ['content' => $content]);
    }

    public static function partial(string $view, array $data = []): string
    {
        $file = base_path('views/' . str_replace('.', '/', $view) . '.php');
        if (!is_file($file)) throw new RuntimeException('View not found: ' . $view);
        return (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
                return (string) ob_get_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        })($file, $data);
    }
}
