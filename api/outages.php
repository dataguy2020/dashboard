<?php
require __DIR__ . '/../config.php';
safe_endpoint(function (): array {
    $pdo=db(); $latest=$pdo->query("SELECT MAX(dt_stamp) FROM md_power_outages_county")->fetchColumn();
    if (!$latest) return ['latest'=>null,'latest_iso'=>null,'latest_epoch'=>null,'timezone'=>APP_TIMEZONE,'counties'=>[]];
    $s=$pdo->prepare("SELECT AREA area, outages, customers, percent_out, dt_stamp FROM md_power_outages_county WHERE dt_stamp=? ORDER BY outages DESC, AREA");
    $snapshot = new DateTimeImmutable((string)$latest, new DateTimeZone(APP_TIMEZONE));
    $s->execute([$latest]);
    return [
        'latest'=>$latest,
        'latest_iso'=>$snapshot->format(DATE_ATOM),
        'latest_epoch'=>$snapshot->getTimestamp(),
        'timezone'=>APP_TIMEZONE,
        'counties'=>$s->fetchAll()
    ];
});
