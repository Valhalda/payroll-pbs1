<?php

declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function render(string $template, array $data = [], string $layout = 'layouts/main'): void
    {
        $data['flashSuccess'] = $this->pullFlash('success');
        $data['flashError'] = $this->pullFlash('error');
        $data['flashWarning'] = $this->pullFlash('warning');
        $data['authUser'] = $_SESSION['auth_user'] ?? null;

        View::render($template, $data, $layout);
    }

    protected function redirect(string $path): void
    {
        header('Location: ' . View::url($path));
        exit;
    }

    protected function setFlash(string $type, string $message): void
    {
        $_SESSION['_flash'][$type] = $message;
    }

    protected function pullFlash(string $type): ?string
    {
        if (!isset($_SESSION['_flash'][$type])) {
            return null;
        }
        $msg = (string)$_SESSION['_flash'][$type];
        unset($_SESSION['_flash'][$type]);
        return $msg;
    }

    protected function json(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function abort(int $statusCode, string $message = ''): void
    {
        http_response_code($statusCode);
        $template = match ($statusCode) {
            403 => 'errors/403',
            404 => 'errors/404',
            default => 'errors/500',
        };
        View::render($template, [
            'pageTitle' => 'Error ' . $statusCode,
            'errorMessage' => $message,
            'authUser' => $_SESSION['auth_user'] ?? null,
        ], isset($_SESSION['auth_user']) ? 'layouts/main' : 'layouts/auth');
        exit;
    }
}
