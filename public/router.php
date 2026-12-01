<?php
declare(strict_types=1);

/**
 * Router for the PHP built-in development server.
 *
 *   php -S 0.0.0.0:8080 -t public public/router.php
 *
 * Production uses Apache with public/.htaccess instead; this file is never
 * required on a real web server.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

// Serve real static assets directly.
if ($path !== '/' && is_file($file) && !str_ends_with($path, '.php')) {
    return false;
}

require __DIR__ . '/index.php';
