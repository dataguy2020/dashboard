<?php

declare(strict_types=1);

/*
 * Copy this file to config.php on the production server.
 * Never commit config.php.
 */

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'replace_with_database_name';
const DB_USER = 'replace_with_database_user';
const DB_PASS = 'replace_with_database_password';
const APP_TIMEZONE = 'America/New_York';

date_default_timezone_set(APP_TIMEZONE);

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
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
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK
    );
    exit;
}

function safe_endpoint(callable $fn): never
{
    try {
        json_response([
            'ok' => true,
            'data' => $fn(),
            'generated_at' => date(DATE_ATOM),
        ]);
    } catch (Throwable $e) {
        error_log('Dashboard endpoint error: ' . $e->getMessage());
        json_response([
            'ok' => false,
            'error' => 'Dashboard query failed.',
        ], 500);
    }
}
