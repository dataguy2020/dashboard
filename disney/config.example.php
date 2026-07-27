<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'dashboard',
        'username' => 'dashboard_user',
        'password' => 'change-me',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'Walt Disney World Wait Times',
        'timezone' => 'America/New_York',
        'history_days_default' => 14,
        'stale_after_minutes' => 15,
    ],
];
