<?php
declare(strict_types=1);
require __DIR__ . '/../config.php';
$eventId = (int) ($argv[1] ?? 0);
if ($eventId < 1) throw new RuntimeException('Provide an event ID.');
$pdo = db();
$q = $pdo->prepare('SELECT snapshot_id,captured_at,payload_json,summary_json FROM operations_event_snapshots WHERE event_id=? ORDER BY captured_at');
$q->execute([$eventId]); $peak = null;
foreach ($q as $snapshot) {
    $outages = (int) ((json_decode((string) $snapshot['summary_json'], true) ?: [])['customers_out'] ?? 0);
    if ($peak === null || $outages > $peak['outages']) $peak = ['outages' => $outages, 'snapshot' => $snapshot];
}
if (!$peak) throw new RuntimeException('No event snapshots found.');
$target = (new DateTimeImmutable($peak['snapshot']['captured_at'], new DateTimeZone('America/New_York')))->setTimezone(new DateTimeZone('UTC'));
$q = $pdo->prepare('SELECT observed_at FROM md_power_outages_zip_history ORDER BY ABS(TIMESTAMPDIFF(SECOND,observed_at,?)) LIMIT 1');
$q->execute([$target->format('Y-m-d H:i:s')]); $observedAt = $q->fetchColumn();
if (!$observedAt) throw new RuntimeException('No ZIP history observations found.');
$q = $pdo->prepare("SELECT LEFT(LPAD(zip_code,5,'0'),5) zip_code,outages,customers,percent_out,observed_at,polled_at FROM md_power_outages_zip_history WHERE observed_at=? ORDER BY outages DESC");
$q->execute([$observedAt]);
$payload = json_decode((string) $peak['snapshot']['payload_json'], true) ?: [];
$payload['zips'] = $q->fetchAll(); $payload['zip_reference_observed_at'] = $observedAt;
$payload['zip_reference_distance_seconds'] = abs((new DateTimeImmutable($observedAt, new DateTimeZone('UTC')))->getTimestamp() - $target->getTimestamp());
$pdo->prepare('UPDATE operations_event_snapshots SET payload_json=? WHERE snapshot_id=?')->execute([json_encode($payload, JSON_THROW_ON_ERROR), $peak['snapshot']['snapshot_id']]);
echo json_encode(['snapshot_id' => $peak['snapshot']['snapshot_id'], 'zip_rows' => count($payload['zips']), 'observed_at' => $observedAt, 'offset_seconds' => $payload['zip_reference_distance_seconds']]), PHP_EOL;
