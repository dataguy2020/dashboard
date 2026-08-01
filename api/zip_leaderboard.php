<?php

declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/_zip_common.php';

safe_endpoint(function (): array {
    $pdo = db();
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 10)));
    $metric = (string)($_GET['metric'] ?? 'outages');
    $allowed = [
        'outages' => 'outages DESC, percent_out DESC',
        'percent' => 'percent_out DESC, outages DESC',
        'customers' => 'customers DESC, outages DESC',
        'newest' => 'first_seen_at DESC',
        'oldest' => 'first_seen_at ASC',
    ];
    if (!isset($allowed[$metric])) {
        $metric = 'outages';
    }

    $sql = "SELECT
                LEFT(LPAD(zip_code, 5, '0'), 5) AS zip_code,
                outages,
                customers,
                percent_out,
                observed_at,
                first_seen_at,
                last_seen_at,
                ingest_time
            FROM md_power_outages_zip_current
            WHERE outages > 0
            ORDER BY {$allowed[$metric]}
            LIMIT {$limit}";
    $rows = $pdo->query($sql)->fetchAll();
    foreach ($rows as &$row) {
        $row['outages'] = (int)$row['outages'];
        $row['customers'] = (int)$row['customers'];
        $row['percent_out'] = (float)$row['percent_out'];
    }
    unset($row);

    return ['metric' => $metric, 'limit' => $limit, 'count' => count($rows), 'rows' => $rows];
});
