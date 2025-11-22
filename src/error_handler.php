<?php

declare(strict_types=1);

if (!function_exists('chorebuddyHandleThrowable')) {
    /**
     * Global exception handler that logs details and shows a friendly error page.
     */
    function chorebuddyHandleThrowable(Throwable $throwable): void
    {
        // format a safe log message: message + file + line
        // avoid leaking stack traces to users.
        $message = sprintf('[ChoreBuddy] %s in %s:%d', $throwable->getMessage(), $throwable->getFile(), $throwable->getLine());
        error_log($message); // write to php error log

        // if headers not sent, set 500 status code
        if (!headers_sent()) {
            http_response_code(500);
        }

        try { // generate a short error support code
            $errorSupportCode = strtoupper(bin2hex(random_bytes(3))); // 3 bytes = 6 hex characters
        } catch (Throwable) {
            // fall back to random int if random_bytes fails
            // extremely rare, but possible if the host's random source is unavailable
            // I don't trust InfinityFree's environment much.
            $errorSupportCode = strtoupper(str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT));
        }

        $errorView = __DIR__ . '/../templates/errors/500.php';
        if (is_file($errorView)) {
            include $errorView;
        } else {
            echo '<h1>Something went wrong</h1>';
            echo '<p>Please try again later. Reference: ' . e($errorSupportCode) . '</p>';
        }

        exit;
    }

    set_exception_handler('chorebuddyHandleThrowable');
}
