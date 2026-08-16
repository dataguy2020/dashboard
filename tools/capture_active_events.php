<?php
declare(strict_types=1);

/** Server-side active-event snapshot scheduler; invoke from cron every 5 min. */
define('EVENTS_LIBRARY_ONLY', true);
require __DIR__ . '/../api/events.php';

$pdo = db();
$locked = (int) $pdo->query("SELECT GET_LOCK('chesapeake_active_event_capture', 0)")->fetchColumn() === 1;
if (!$locked) {
    fwrite(STDOUT, "Another event-capture run is in progress; skipped.\n");
    exit(0);
}

try {
    $events = $pdo->query(
        "SELECT e.event_id,e.event_name,e.capture_interval_minutes,s.last_capture_at
         FROM operations_events e
         LEFT JOIN (
             SELECT event_id, MAX(captured_at) AS last_capture_at
             FROM operations_event_snapshots
             GROUP BY event_id
         ) s ON s.event_id=e.event_id
         WHERE e.status='ACTIVE'
         ORDER BY e.event_id"
    )->fetchAll();

    foreach ($events as $event) {
        $interval = max(5, min(240, (int) ($event['capture_interval_minutes'] ?? 15)));
        $lastCapture = trim((string) ($event['last_capture_at'] ?? ''));
        if ($lastCapture !== '' && strtotime($lastCapture) !== false && strtotime($lastCapture) > time() - ($interval * 60)) {
            continue;
        }
        $pdo->beginTransaction();
        try {
            event_capture($pdo, (int) $event['event_id'], 'AUTO');
            $pdo->commit();
            fwrite(STDOUT, sprintf("Captured active event %d: %s\n", $event['event_id'], $event['event_name']));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fwrite(STDERR, sprintf("Event %d failed: %s\n", $event['event_id'], $e->getMessage()));
        }
    }
    if (!$events) fwrite(STDOUT, "No active event is due for capture.\n");
} finally {
    $pdo->query("SELECT RELEASE_LOCK('chesapeake_active_event_capture')");
}
