<?php

declare(strict_types=1);

require __DIR__ . '/../config.php';

$started = microtime(true);
$database = ['status' => 'down'];
$status = 200;

try {
    $statement = db()->query('SELECT 1 AS healthy');
    $row = $statement->fetch();
    $database = [
        'status' => (($row['healthy'] ?? null) == 1) ? 'up' : 'degraded',
    ];
} catch (Throwable $e) {
    $status = 503;
    error_log('Dashboard health check failed: ' . $e->getMessage());
}

$version = trim((string) @file_get_contents(__DIR__ . '/../VERSION')) ?: 'unknown';
$deployment = null;
$deploymentFile = __DIR__ . '/../version.json';
if (is_readable($deploymentFile)) {
    $decoded = json_decode((string) file_get_contents($deploymentFile), true);
    if (is_array($decoded)) {
        $deployment = $decoded;
    }
}

json_response([
    'status' => $status === 200 ? 'up' : 'degraded',
    'version' => $version,
    'database' => $database,
    'deployment' => $deployment,
    'response_ms' => round((microtime(true) - $started) * 1000, 2),
    'timestamp' => date(DATE_ATOM),
], $status);
