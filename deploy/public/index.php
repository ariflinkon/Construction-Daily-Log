<?php

/*
 * Goes to public_html/sitelog/index.php. The application itself stays outside the web root.
 * Laravel must see the whole path, /sitelog included, because its routes carry that prefix.
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$app = dirname(__DIR__, 2).'/sitelog-app';

if (file_exists($maintenance = $app.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $app.'/vendor/autoload.php';

(require_once $app.'/bootstrap/app.php')->handleRequest(Request::capture());
