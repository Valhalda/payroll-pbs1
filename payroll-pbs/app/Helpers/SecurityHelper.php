<?php

declare(strict_types=1);

namespace App\Helpers;

final class SecurityHelper
{
    public static function e(?string $value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function generateCsrfToken(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['_csrf_token'];
    }

    public static function rotateCsrfToken(): string
    {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        return (string)$_SESSION['_csrf_token'];
    }

    public static function csrfField(): string
    {
        $token = self::generateCsrfToken();
        return '<input type="hidden" name="_csrf_token" value="' . self::e($token) . '">';
    }

    public static function verifyCsrfToken(?string $token): bool
    {
        $sessionToken = $_SESSION['_csrf_token'] ?? '';
        if (!is_string($token) || $sessionToken === '' || $token === '') {
            return false;
        }
        return hash_equals($sessionToken, $token);
    }

    public static function sanitizeString(?string $value, int $maxLength = 255): string
    {
        $trimmed = trim((string)($value ?? ''));
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', $trimmed) ?? '';
        if (mb_strlen($cleaned, 'UTF-8') > $maxLength) {
            return mb_substr($cleaned, 0, $maxLength, 'UTF-8');
        }
        return $cleaned;
    }

    public static function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return substr((string)$ip, 0, 45);
    }

    public static function userAgent(): string
    {
        return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'), 0, 255);
    }

    public static function generateIdempotencyKey(string $prefix = 'op'): string
    {
        $cleanPrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'op';
        return substr($cleanPrefix, 0, 24) . '_' . bin2hex(random_bytes(16));
    }
}
