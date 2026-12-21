<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Throwable;

class Installer
{
    public static function lockPath(): string
    {
        return config('billing.install_lock') ?: storage_path('app/installed');
    }

    public static function envPath(): string
    {
        return config('billing.env_path') ?: base_path('.env');
    }

    public static function guarding(): bool
    {
        if (config('billing.force_install')) {
            return ! self::complete();
        }

        return ! app()->environment('testing') && ! self::complete();
    }

    public static function complete(): bool
    {
        if (is_file(self::lockPath())) {
            return true;
        }
        try {
            if (Schema::hasTable('users') && DB::table('users')->exists()) {
                if (! app()->environment('testing')) {
                    self::markComplete();
                }

                return true;
            }
        } catch (Throwable) {
        }

        return false;
    }

    public static function markComplete(): void
    {
        $dir = dirname(self::lockPath());
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents(self::lockPath(), now()->toIso8601String(), LOCK_EX);
    }

    public static function prepareRuntime(): void
    {
        if (! self::guarding()) {
            return;
        }
        config([
            'session.driver' => 'file',
            'cache.default' => 'file',
            'queue.default' => 'sync',
        ]);
    }

    public static function requirements(): array
    {
        $checks = [
            ['PHP 8.2 or newer', version_compare(PHP_VERSION, '8.2.0', '>=')],
            ['PDO extension', extension_loaded('pdo')],
            ['Mbstring extension', extension_loaded('mbstring')],
            ['OpenSSL extension', extension_loaded('openssl')],
            ['Tokenizer extension', extension_loaded('tokenizer')],
            ['XML extension', extension_loaded('xml')],
            ['Ctype extension', extension_loaded('ctype')],
            ['JSON extension', extension_loaded('json')],
            ['Fileinfo extension', extension_loaded('fileinfo')],
            ['GD extension', extension_loaded('gd')],
            ['SQLite or MySQL PDO driver', extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql')],
            ['storage is writable', is_writable(storage_path()) && is_writable(storage_path('framework')) && is_writable(storage_path('logs'))],
            ['bootstrap/cache is writable', is_writable(base_path('bootstrap/cache'))],
            ['.env can be written', self::envWritable()],
        ];

        return array_map(fn ($row) => ['label' => $row[0], 'ok' => $row[1]], $checks);
    }

    public static function requirementsPass(): bool
    {
        return collect(self::requirements())->every(fn ($row) => $row['ok']);
    }

    public static function envWritable(): bool
    {
        $path = self::envPath();

        return is_file($path) ? is_writable($path) : is_writable(dirname($path));
    }

    public static function testDatabase(array $db): void
    {
        if ($db['driver'] === 'sqlite') {
            if (! extension_loaded('pdo_sqlite')) {
                throw new RuntimeException('The SQLite PDO driver is not installed.');
            }
            $path = $db['database'];
            $dir = dirname($path);
            if (! is_dir($dir) || ! is_writable($dir)) {
                throw new RuntimeException('The SQLite folder is not writable.');
            }
            if (! is_file($path) && file_put_contents($path, '') === false) {
                throw new RuntimeException('The SQLite database file could not be created.');
            }
            new PDO('sqlite:'.$path);

            return;
        }
        if (! extension_loaded('pdo_mysql')) {
            throw new RuntimeException('The MySQL PDO driver is not installed.');
        }
        $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $db['host'], $db['port']);
        $pdo = new PDO($dsn, $db['username'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        $name = $db['database'];
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `'.$name.'`');
    }

    public static function writeEnv(array $values): void
    {
        $path = self::envPath();
        if (! is_file($path)) {
            $example = base_path('.env.example');
            if (! is_file($example) || ! copy($example, $path)) {
                throw new RuntimeException('The environment file could not be created.');
            }
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('The environment file could not be read.');
        }
        foreach ($values as $key => $value) {
            $line = $key.'='.self::encode((string) $value);
            if (preg_match('/^'.preg_quote($key, '/').'=.*/m', $content)) {
                $content = preg_replace('/^'.preg_quote($key, '/').'=.*/m', $line, $content, 1);
            } else {
                $content = rtrim($content).PHP_EOL.$line.PHP_EOL;
            }
        }
        if (file_put_contents($path, $content, LOCK_EX) === false) {
            throw new RuntimeException('The environment file could not be saved.');
        }
    }

    public static function apply(array $env): void
    {
        config([
            'app.name' => $env['APP_NAME'] ?? config('app.name'),
            'app.env' => $env['APP_ENV'] ?? config('app.env'),
            'app.debug' => false,
            'app.url' => $env['APP_URL'] ?? config('app.url'),
            'app.key' => $env['APP_KEY'] ?? config('app.key'),
            'database.default' => $env['DB_CONNECTION'],
            'database.connections.sqlite.database' => $env['DB_DATABASE'] ?? database_path('database.sqlite'),
            'database.connections.mysql.host' => $env['DB_HOST'] ?? '127.0.0.1',
            'database.connections.mysql.port' => $env['DB_PORT'] ?? '3306',
            'database.connections.mysql.database' => $env['DB_DATABASE'] ?? '',
            'database.connections.mysql.username' => $env['DB_USERNAME'] ?? '',
            'database.connections.mysql.password' => $env['DB_PASSWORD'] ?? '',
            'mail.default' => $env['MAIL_MAILER'],
            'mail.from.address' => $env['MAIL_FROM_ADDRESS'],
            'mail.from.name' => $env['MAIL_FROM_NAME'],
            'services.resend.key' => $env['RESEND_API_KEY'] ?? '',
            'queue.default' => 'sync',
            'session.driver' => 'file',
            'cache.default' => 'file',
        ]);
        DB::purge();
        DB::reconnect();
    }

    public static function install(array $input): void
    {
        if (self::complete()) {
            throw new RuntimeException('This application is already installed.');
        }
        self::testDatabase($input['database']);
        $key = 'base64:'.base64_encode(random_bytes(32));
        $local = self::isLocalUrl($input['app_url']);
        $env = [
            'APP_NAME' => $input['company'] ?: 'Invoicing',
            'APP_ENV' => $local ? 'local' : 'production',
            'APP_KEY' => $key,
            'APP_DEBUG' => 'false',
            'APP_URL' => rtrim($input['app_url'], '/'),
            'LOCAL_DEMO' => 'false',
            'DB_CONNECTION' => $input['database']['driver'],
            'DB_HOST' => $input['database']['host'] ?? '127.0.0.1',
            'DB_PORT' => $input['database']['port'] ?? '3306',
            'DB_DATABASE' => $input['database']['database'],
            'DB_USERNAME' => $input['database']['username'] ?? '',
            'DB_PASSWORD' => $input['database']['password'] ?? '',
            'SESSION_DRIVER' => 'database',
            'QUEUE_CONNECTION' => 'sync',
            'CACHE_STORE' => 'database',
            'MAIL_MAILER' => $input['mail']['mailer'],
            'MAIL_FROM_ADDRESS' => $input['mail']['from_address'],
            'MAIL_FROM_NAME' => $input['mail']['from_name'],
            'RESEND_API_KEY' => $input['mail']['resend_key'] ?? '',
            'RESEND_KEY' => $input['mail']['resend_key'] ?? '',
            'TURNSTILE_SITE_KEY' => $input['turnstile_site'] ?? '',
            'TURNSTILE_SECRET' => $input['turnstile_secret'] ?? '',
        ];
        self::writeEnv($env);
        self::apply($env);
        if (! app()->environment('testing') && is_file(base_path('bootstrap/cache/config.php'))) {
            Artisan::call('config:clear');
            self::apply($env);
        }
        Artisan::call('migrate', ['--force' => true]);
        DB::transaction(function () use ($input) {
            $workspace = Workspace::create([
                'slug' => $input['slug'],
                'business_name' => $input['company'] ?: null,
                'website_url' => $input['website_url'] ?: null,
                'recipients' => $input['email'],
            ]);
            $user = User::create([
                'name' => $input['name'],
                'email' => strtolower($input['email']),
                'password' => $input['password'],
            ]);
            $workspace->add('memberships', ['user_id' => $user->id, 'role' => 'Owner']);
        });
        self::markComplete();
    }

    public static function sendTest(array $mail, string $to): void
    {
        config([
            'mail.default' => $mail['mailer'],
            'mail.from.address' => $mail['from_address'],
            'mail.from.name' => $mail['from_name'],
            'services.resend.key' => $mail['resend_key'] ?? '',
        ]);
        Mail::raw('This is a test message from the invoicing installer.', function ($message) use ($to) {
            $message->to($to)->subject('Installer test email');
        });
    }

    public static function isLocalUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    private static function encode(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\\/-]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }
}
