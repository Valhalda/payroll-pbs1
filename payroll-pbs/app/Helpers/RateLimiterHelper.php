<?php

declare(strict_types=1);

namespace App\Helpers;

final class RateLimiterHelper
{
    private static function filePath(string $key): string
    {
        $hash = hash('sha256', $key);
        return BASE_PATH . '/storage/rate_limit/' . $hash . '.json';
    }

    public static function checkLockout(string $ip, string $username, int $maxAttempts, int $lockoutSeconds): int
    {
        $key = $ip . '|' . strtolower(trim($username));
        $file = self::filePath($key);
        if (!is_file($file)) {
            return 0;
        }

        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return 0;
        }

        $now = time();
        $lockedUntil = (int)($data['locked_until'] ?? 0);
        if ($lockedUntil > $now) {
            return $lockedUntil - $now;
        }

        $windowStart = (int)($data['first_attempt_at'] ?? 0);
        if ($now - $windowStart > $lockoutSeconds) {
            @unlink($file);
            return 0;
        }

        $attempts = (int)($data['attempts'] ?? 0);
        if ($attempts >= $maxAttempts) {
            return max(1, $lockoutSeconds - ($now - $windowStart));
        }

        return 0;
    }

    public static function recordFailure(string $ip, string $username, int $maxAttempts, int $lockoutSeconds): void
    {
        $key = $ip . '|' . strtolower(trim($username));
        $file = self::filePath($key);
        $now = time();

        $data = [
            'attempts' => 0,
            'first_attempt_at' => $now,
            'locked_until' => 0,
        ];

        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return;
        }

        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $existing = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (is_array($existing) && ($now - (int)($existing['first_attempt_at'] ?? 0)) <= $lockoutSeconds) {
                $data = $existing;
            }

            $data['attempts'] = (int)$data['attempts'] + 1;
            if ($data['attempts'] >= $maxAttempts) {
                $data['locked_until'] = $now + $lockoutSeconds;
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string)json_encode($data));
            fflush($fp);
            flock($fp, LOCK_UN);
        }

        fclose($fp);
    }

    public static function clear(string $ip, string $username): void
    {
        $key = $ip . '|' . strtolower(trim($username));
        $file = self::filePath($key);
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
