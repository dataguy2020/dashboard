<?php
declare(strict_types=1);

function app_config(): array
{
    static $config;
    if ($config !== null) return $config;
    $path = __DIR__ . '/config.php';
    if (!is_file($path)) {
        http_response_code(500);
        throw new RuntimeException('Missing config.php. Copy config.example.php to config.php and update database credentials.');
    }
    $config = require $path;
    date_default_timezone_set($config['app']['timezone'] ?? 'America/New_York');
    return $config;
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $db = app_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], $db['port'], $db['database'], $db['charset'] ?? 'utf8mb4');
    $pdo = new PDO($dsn, $db['username'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function clamp_int(mixed $value, int $min, int $max, int $default): int
{
    if (!is_numeric($value)) return $default;
    return max($min, min($max, (int)$value));
}

function allowed_period(string $period): string
{
    return in_array($period, ['hourly','daily','weekly','monthly','yearly'], true) ? $period : 'daily';
}

function sql_period_config(string $period): array
{
    return match ($period) {
        'hourly' => ['table'=>'disney_wait_hourly','bucket'=>'bucket_start','label'=>'%b %e %l %p'],
        'weekly' => ['table'=>'disney_wait_weekly','bucket'=>'week_start','label'=>'Week of %b %e'],
        'monthly' => ['table'=>'disney_wait_monthly','bucket'=>'month_start','label'=>'%b %Y'],
        'yearly' => ['table'=>'disney_wait_yearly','bucket'=>'year_number','label'=>'%Y'],
        default => ['table'=>'disney_wait_daily','bucket'=>'bucket_date','label'=>'%b %e'],
    };
}

function table_exists(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) return $cache[$table];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
    $stmt->execute(['t'=>$table]);
    return $cache[$table] = ((int)$stmt->fetchColumn() > 0);
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = "$table.$column";
    if (array_key_exists($key, $cache)) return $cache[$key];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
    $stmt->execute(['t'=>$table,'c'=>$column]);
    return $cache[$key] = ((int)$stmt->fetchColumn() > 0);
}
