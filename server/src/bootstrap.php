<?php
declare(strict_types=1);

// Load .env from the project root when it exists.
$envFile = dirname(__DIR__, 2) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (getenv($key) === false) {
            putenv($key . '=' . trim($value, "\"'"));
        }
    }
}

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

function config(string $key, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = [
            'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
            'db_port' => getenv('DB_PORT') ?: '3307',
            'db_name' => getenv('DB_NAME') ?: 'portal',
            'db_user' => getenv('DB_USER') ?: 'root',
            'db_pass' => getenv('DB_PASS') ?: '',
            'app_url' => rtrim(getenv('APP_URL') ?: 'http://localhost:5173', '/'),
            'app_key' => getenv('APP_KEY') ?: 'dev-only-change-me',
            'paystack_secret' => getenv('PAYSTACK_SECRET_KEY') ?: '',
            'media_dir' => dirname(__DIR__) . '/storage/media',
        ];
    }
    return $config[$key] ?? $default;
}

function json_response(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
