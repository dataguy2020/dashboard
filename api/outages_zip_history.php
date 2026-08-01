<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $pdo = db();
    $zip = preg_replace('/\D/', '', (string)($_GET['zip'] ?? ''));
    $range = (string)($_GET['range'] ?? '7d');
    $allowed = ['24h','7d','30d','90d','1y','all'];
    if (!in_array($range, $allowed, true)) $range = '7d';
    if (strlen($zip) !== 5) return ['zip_code'=>null,'range'=>$range,'points'=>[]];

    $latest = $pdo->prepare('SELECT MAX(observed_at) FROM md_power_outages_zip_history WHERE zip_code = ?');
    $latest->execute([$zip]);
    $latestValue = $latest->fetchColumn();
    if (!$latestValue) return ['zip_code'=>$zip,'range'=>$range,'latest'=>null,'points'=>[]];

    $latestDate = new DateTimeImmutable((string)$latestValue, new DateTimeZone('UTC'));
    $start = match ($range) {
        '24h' => $latestDate->modify('-24 hours'),
        '30d' => $latestDate->modify('-30 days'),
        '90d' => $latestDate->modify('-90 days'),
        '1y' => $latestDate->modify('-1 year'),
        'all' => null,
        default => $latestDate->modify('-7 days'),
    };
    $sql = 'SELECT observed_at, MAX(outages) outages, MAX(customers) customers, MAX(percent_out) percent_out FROM md_power_outages_zip_history WHERE zip_code = ?';
    $params = [$zip];
    if ($start) { $sql .= ' AND observed_at >= ?'; $params[] = $start->format('Y-m-d H:i:s'); }
    $sql .= ' GROUP BY observed_at ORDER BY observed_at';
    $stmt = $pdo->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
    if (count($rows) > 1000) {
        $step = count($rows)/1000; $sampled=[];
        for ($i=0.0;(int)$i<count($rows);$i+=$step) $sampled[]=$rows[(int)$i];
        $rows=$sampled;
    }
    $points = array_map(static function(array $r): array {
        $dt = new DateTimeImmutable((string)$r['observed_at'], new DateTimeZone('UTC'));
        return ['timestamp'=>$r['observed_at'],'timestamp_iso'=>$dt->format(DATE_ATOM),'timestamp_epoch'=>$dt->getTimestamp(),'outages'=>(int)$r['outages'],'customers'=>(int)$r['customers'],'percent_out'=>(float)$r['percent_out']];
    }, $rows);
    return ['zip_code'=>$zip,'range'=>$range,'latest'=>$latestValue,'timezone'=>'UTC','points'=>$points];
});
