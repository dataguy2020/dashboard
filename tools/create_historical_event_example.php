<?php
declare(strict_types=1);
require __DIR__ . '/../config.php';
$pdo = db();
$name = 'Historical county outage impact review - August 10, 2026';
$find = $pdo->prepare('SELECT event_id FROM operations_events WHERE event_name=?');
$find->execute([$name]);
$event = $find->fetch();
if (!$event) {
    $rows = $pdo->query("SELECT dt_stamp,SUM(outages) outages,SUM(customers) customers FROM md_power_outages_county WHERE dt_stamp>='2026-08-10 17:00:00' AND dt_stamp<'2026-08-10 20:00:00' GROUP BY dt_stamp ORDER BY dt_stamp")->fetchAll();
    if (!$rows) throw new RuntimeException('Historical observations unavailable.');
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO operations_events (event_name,event_description,status,started_at,ended_at) VALUES (?,?,'CLOSED',?,?)")->execute([$name, 'Source-backed retrospective example using county outage observations. This is an analytical review, not a declared incident.', $rows[0]['dt_stamp'], $rows[count($rows) - 1]['dt_stamp']]);
        $event = ['event_id' => (int) $pdo->lastInsertId()];
        $insert = $pdo->prepare("INSERT INTO operations_event_snapshots (event_id,captured_at,trigger_type,summary_json,payload_json) VALUES (?,?, 'HISTORICAL',?,?)");
        $county = $pdo->prepare('SELECT AREA area,outages,customers,percent_out,dt_stamp FROM md_power_outages_county WHERE dt_stamp=? ORDER BY AREA');
        foreach ($rows as $row) {
            $county->execute([$row['dt_stamp']]);
            $summary = ['captured_at' => $row['dt_stamp'], 'active_alerts' => null, 'customers_out' => (int) $row['outages'], 'customers_represented' => (int) $row['customers'], 'road_closures' => null, 'flood_stage_gauges' => null, 'airports_impacted' => null];
            $payload = ['county' => $county->fetchAll(), 'provenance' => 'Historical county outage observation imported for retrospective event review.'];
            $insert->execute([$event['event_id'], $row['dt_stamp'], json_encode($summary, JSON_THROW_ON_ERROR), json_encode($payload, JSON_THROW_ON_ERROR)]);
        }
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
echo $event['event_id'], PHP_EOL;
