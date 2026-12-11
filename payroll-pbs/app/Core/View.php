<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    public static function baseUrl(): string
    {
        if (PHP_SAPI === 'cli') {
            $appConfig = require BASE_PATH . '/config/app.php';
            return rtrim((string)$appConfig['base_url'], '/');
        }

        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.') {
            return '';
        }
        return rtrim($dir, '/');
    }

    public static function url(string $path = '/'): string
    {
        $normalized = '/' . ltrim($path, '/');
        return self::baseUrl() . $normalized;
    }

    public static function asset(string $path): string
    {
        return self::baseUrl() . '/assets/' . ltrim($path, '/');
    }

    public static function render(string $template, array $data = [], string $layout = 'layouts/main'): void
    {
        $viewFile = BASE_PATH . '/app/Views/' . ltrim($template, '/') . '.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException('View tidak ditemukan: ' . $template);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string)ob_get_clean();

        if ($layout === '') {
            echo $content;
            return;
        }

        $layoutFile = BASE_PATH . '/app/Views/' . ltrim($layout, '/') . '.php';
        if (!is_file($layoutFile)) {
            throw new RuntimeException('Layout tidak ditemukan: ' . $layout);
        }

        require $layoutFile;
    }
}
