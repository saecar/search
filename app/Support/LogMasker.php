<?php

namespace App\Support;

class LogMasker
{
    /**
     * Mask email address for logging in production (e.g., j***@example.com).
     */
    public static function maskEmail(?string $email): string
    {
        if (empty($email)) {
            return '';
        }

        if (! app()->environment('production')) {
            return $email;
        }

        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }

        $local = $parts[0];
        $domain = $parts[1];

        $maskedLocal = mb_substr($local, 0, 1).'***';

        return "{$maskedLocal}@{$domain}";
    }
}
