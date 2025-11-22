<?php

declare(strict_types=1);

if (!function_exists('e')) {
    /**
     * Escapes a value for safe HTML output.
     * @param mixed $value The value to escape.
     * @return string The escaped string.
     */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('formatDateValue')) {
    /**
     * Formats a datetime string with graceful fallbacks.
     */
    function formatDateValue(?string $datetime, string $format, string $placeholder = '—'): string
    {
        if ($datetime === null || trim($datetime) === '') {
            return $placeholder;
        }

        try {
            $dt = new \DateTimeImmutable($datetime);
            return $dt->format($format);
        } catch (\Throwable) {
            $timestamp = strtotime($datetime);
            return $timestamp !== false ? date($format, $timestamp) : $placeholder;
        }
    }
}

if (!function_exists('formatDateTime')) {
    function formatDateTime(?string $datetime, string $format = 'M j, Y g:i a', string $placeholder = '—'): string
    {
        return formatDateValue($datetime, $format, $placeholder);
    }
}

if (!function_exists('formatDate')) {
    function formatDate(?string $datetime, string $placeholder = '—'): string
    {
        return formatDateValue($datetime, 'M j, Y', $placeholder);
    }
}

if (!function_exists('redirectWithFlash')) {
    /**
     * Stores a flash message in the session and redirects back to the current admin page.
     */
    function redirectWithFlash(string $type, string $message, string $returnQuery = '', string $flashKey = 'admin_flash', ?string $targetPath = null): void
    {
        $_SESSION[$flashKey] = ['type' => $type, 'message' => $message];

        if ($targetPath === null || $targetPath === '') {
            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $publicSegment = '/public/';

            if ($scriptName !== '' && ($pos = strpos($scriptName, $publicSegment)) !== false) {
                $targetPath = ltrim(substr($scriptName, $pos + strlen($publicSegment)), '/');
            } else {
                $targetPath = ltrim($scriptName, '/');
            }
        }

        $targetUrl = $targetPath !== '' ? appUrl($targetPath) : appUrl();
        header('Location: ' . $targetUrl . $returnQuery);
        exit;
    }
}
