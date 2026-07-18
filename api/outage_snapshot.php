<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $pdo = db();
    $requested = isset($_GET['timestamp']) ? (int)$_GET['timestamp'] : 0;
    if ($requested <= 0) {
        $stamp = $pdo->query("SELECT MAX(dt_stamp) FROM md_power_outages_county")->fetchColumn();
    } else {
        $dt = (new DateTimeImmutable('@'.$requested))->setTimezone(new DateTimeZone(APP_TIMEZONE));
        $stmt = $pdo->prepare("SELECT MAX(dt_stamp) FROM md_power_outages_county WHERE dt_stamp <= ?");
        $stmt->execute([$dt->format('Y-m-d H:i:s')]);
        $stamp = $stmt->fetchColumn();
    }
    if (!$stamp) return ['timestamp'=>null,'timestamp_epoch'=>null,'counties'=>[]];
    $stmt = $pdo->prepare("SELECT area, outages, customers, percent_out, dt_stamp FROM md_power_outages_county WHERE dt_stamp = ? ORDER BY area");
    $stmt->execute([$stamp]);
    $rows = $stmt->fetchAll();
    $tz = new DateTimeZone(APP_TIMEZONE);
    $dt = new DateTimeImmutable((string)$stamp, $tz);
    return [
        'timestamp'=>(string)$stamp,
        'timestamp_iso'=>$dt->format(DATE_ATOM),
        'timestamp_epoch'=>$dt->getTimestamp(),
        'counties'=>array_map(static fn(array $r): array => [
            'area'=>$r['area'], 'outages'=>(int)$r['outages'], 'customers'=>(int)$r['customers'],
            'percent_out'=>(float)$r['percent_out'], 'dt_stamp'=>$r['dt_stamp']
        ], $rows)
    ];
});
