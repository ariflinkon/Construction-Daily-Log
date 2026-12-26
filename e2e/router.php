<?php

/*
 * PHP's own server for the browser tests, laid out as on the live host: the files of public/ and the app under /construction-management.
 * The service worker depends on it, because it only serves what lies below its own address.
 */
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = dirname(__DIR__).'/public'.substr($path, strlen('/construction-management'));
if (str_starts_with($path, '/construction-management/') && ! str_contains($path, '..') && is_file($file) && ! str_ends_with($file, '.php')) {
    header('Content-Type: '.(['js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'woff2' => 'font/woff2'][pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);

    return;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
require dirname(__DIR__).'/public/index.php';
