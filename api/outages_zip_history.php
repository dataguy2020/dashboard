<?php

declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/_zip_common.php';

safe_endpoint(function (): array {
    $pdo = db();
    $zip = zip_clean_code($_GET['zip'] ?? '');
    $range = (string)($_GET['range'] ?? '');
    if ($range === '' && isset($_GET['days'])) {
        $days = max(1, min(3650, (int)$_GET['days']));
        $range = $days === 1 ? '24h' : ($days === 7 ? '7d' : ($days === 30 ? '30d' : ($days === 90 ? '90d' : ($days === 365 ? '1y' : 'custom'))));
    }
    $allowed = ['24h', '7d', '30d', '90d', '1y', 'all', 'custom'];
    if (!in_array($range, $allowed, true)) {
        $range = '7d';
    }
    if ($zip === '') {
        return ['zip_code' => null, 'range' => $range, 'latest' => null, 'points' => []];
    }

    $latestStmt = $pdo->prepare('SELECT MAX(observed_at) FROM md_power_outages_zip_history WHERE LEFT(LPAD(zip_code, 5, \'0\'), 5) = ?');
    $latestStmt->execute([$zip]);
    $latestValue = $latestStmt->fetchColumn();
    if (!$latestValue) {
        return ['zip_code' => $zip, 'range' => $range, 'latest' => null, 'points' => []];
    }

    $latestDate = new DateTimeImmutable((string)$latestValue, new DateTimeZone('UTC'));
    if ($range === 'custom') {
        $days = max(1, min(3650, (int)($_GET['days'] ?? 7)));
        $start = $latestDate->modify('-' . $days . ' days');
    } else {
        $start = zip_range_start($range, $latestDate);
    }

    $sql = "SELECT
                observed_at,
                MAX(outages) AS outages,
                MAX(customers) AS customers,
                MAX(percent_out) AS percent_out,
                MAX(polled_at) AS polled_at
            FROM md_power_outages_zip_history
            WHERE LEFT(LPAD(zip_code, 5, '0'), 5) = ?";
    $params = [$zip];
    if ($start !== null) {
        $sql .= ' AND observed_at >= ?';
        $params[] = $start->format('Y-m-d H:i:s');
    }
    $sql .= ' GROUP BY observed_at ORDER BY observed_at';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = zip_downsample($stmt->fetchAll(), 1000);

    $points = array_map(static function (array $row): array {
        $dt = new DateTimeImmutable((string)$row['observed_at'], new DateTimeZone('UTC'));
        return [
            'timestamp' => $row['observed_at'],
            'timestamp_iso' => $dt->format(DATE_ATOM),
            'timestamp_epoch' => $dt->getTimestamp(),
            'outages' => (int)$row['outages'],
            'customers' => (int)$row['customers'],
            'percent_out' => (float)$row['percent_out'],
            'polled_at' => $row['polled_at'],
        ];
    }, $rows);

    return [
        'zip_code' => $zip,
        'range' => $range,
        'latest' => $latestValue,
        'timezone' => 'UTC',
        'display_timezone' => 'America/New_York',
        'point_count' => count($points),
        'points' => $points,
    ];
});
