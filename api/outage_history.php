<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $pdo = db();
    $range = $_GET['range'] ?? '7d';
    $allowedRanges = ['24h', '7d', '30d', '90d', '180d', '1y', '3y', 'all'];
    if (!in_array($range, $allowedRanges, true)) $range = '7d';

    $scope = ($_GET['scope'] ?? 'state') === 'county' ? 'county' : 'state';
    $county = trim((string)($_GET['county'] ?? ''));
    if ($scope === 'county' && $county === '') $scope = 'state';

    $latest = $pdo->query("SELECT MAX(dt_stamp) FROM md_power_outages_county")->fetchColumn();
    if (!$latest) {
        return ['scope'=>$scope, 'county'=>$county ?: null, 'range'=>$range, 'latest'=>null, 'points'=>[]];
    }

    $latestDate = new DateTimeImmutable((string)$latest, new DateTimeZone(APP_TIMEZONE));
    $start = null;
    if ($range !== 'all') {
        $start = match ($range) {
            '24h' => $latestDate->modify('-24 hours'),
            '30d' => $latestDate->modify('-30 days'),
            '90d' => $latestDate->modify('-90 days'),
            '180d' => $latestDate->modify('-180 days'),
            '1y' => $latestDate->modify('-1 year'),
            '3y' => $latestDate->modify('-3 years'),
            default => $latestDate->modify('-7 days'),
        };
    }

    $params = [];
    $where = [];
    if ($start) {
        $where[] = 'dt_stamp >= ?';
        $params[] = $start->format('Y-m-d H:i:s');
    }

    if ($scope === 'county') {
        $where[] = 'AREA = ?';
        $params[] = $county;
        $sql = "SELECT dt_stamp, MAX(outages) AS outages, MAX(customers) AS customers
                FROM md_power_outages_county" . ($where ? ' WHERE '.implode(' AND ', $where) : '') . "
                GROUP BY dt_stamp ORDER BY dt_stamp";
    } else {
        $sql = "SELECT dt_stamp, SUM(outages) AS outages, SUM(customers) AS customers
                FROM md_power_outages_county" . ($where ? ' WHERE '.implode(' AND ', $where) : '') . "
                GROUP BY dt_stamp ORDER BY dt_stamp";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Keep long-range charts responsive while retaining the first, last, and extrema-like shape.
    $maxPoints = 1200;
    if (count($rows) > $maxPoints) {
        $step = count($rows) / $maxPoints;
        $sampled = [];
        for ($i = 0.0; (int)$i < count($rows); $i += $step) $sampled[] = $rows[(int)$i];
        if ($sampled && end($sampled)['dt_stamp'] !== end($rows)['dt_stamp']) $sampled[] = end($rows);
        $rows = $sampled;
    }

    $tz = new DateTimeZone(APP_TIMEZONE);
    $points = array_map(static function (array $row) use ($tz): array {
        $dt = new DateTimeImmutable((string)$row['dt_stamp'], $tz);
        $customers = (int)($row['customers'] ?? 0);
        $outages = (int)($row['outages'] ?? 0);
        return [
            'timestamp' => $row['dt_stamp'],
            'timestamp_iso' => $dt->format(DATE_ATOM),
            'timestamp_epoch' => $dt->getTimestamp(),
            'outages' => $outages,
            'customers' => $customers,
            'percent_out' => $customers > 0 ? ($outages / $customers) * 100 : 0,
        ];
    }, $rows);

    return [
        'scope' => $scope,
        'county' => $scope === 'county' ? $county : null,
        'range' => $range,
        'latest' => $latest,
        'timezone' => APP_TIMEZONE,
        'point_count' => count($points),
        'points' => $points,
    ];
});
