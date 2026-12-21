<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$root = dirname(__DIR__);

$fail = function (string $message): void {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
};

if (PHP_VERSION_ID < 80200) {
    $fail('This application needs PHP 8.2 or newer. This server is running PHP '.PHP_VERSION.'.');
}

if (! is_file($root.'/vendor/autoload.php')) {
    $fail('Composer dependencies are missing. Upload the vendor folder, or run composer install --no-dev --optimize-autoloader on the server.');
}

foreach ([$root.'/storage', $root.'/storage/framework', $root.'/storage/framework/sessions', $root.'/storage/framework/views', $root.'/storage/logs', $root.'/bootstrap/cache'] as $dir) {
    if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
        $fail('The folder '.$dir.' could not be created. Make storage and bootstrap/cache writable.');
    }
    if (! is_writable($dir)) {
        $fail('The folder '.$dir.' is not writable. Set storage and bootstrap/cache to 775.');
    }
}

$env = $root.'/.env';
if (! is_file($env)) {
    if (! is_file($root.'/.env.example') || ! copy($root.'/.env.example', $env)) {
        $fail('The .env file is missing and could not be created from .env.example.');
    }
}

$envBody = file_get_contents($env);
if ($envBody !== false && ! preg_match('/^APP_KEY=base64:.+/m', $envBody)) {
    $key = 'base64:'.base64_encode(random_bytes(32));
    $envBody = preg_match('/^APP_KEY=.*/m', $envBody)
        ? preg_replace('/^APP_KEY=.*/m', 'APP_KEY='.$key, $envBody, 1)
        : rtrim($envBody).PHP_EOL.'APP_KEY='.$key.PHP_EOL;
    if (file_put_contents($env, $envBody, LOCK_EX) === false) {
        $fail('APP_KEY is empty and .env is not writable.');
    }
}

if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

require $root.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $root.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
