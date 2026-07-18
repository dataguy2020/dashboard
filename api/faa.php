<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    // The scraper stores a complete snapshot on every retrieval. Restrict the
    // dashboard to the newest snapshot so advisories that disappeared from the
    // FAA feed do not remain visible.
    $latestReceived = db()->query(
        'SELECT MAX(received_at) FROM faa_airport_advisories'
    )->fetchColumn();

    if (!$latestReceived) {
        return [];
    }

    // Include advisories that are active now and advisories scheduled to start
    // within the next six hours. Anything with a known end time that has
    // already expired is excluded. Records without FAA start/end timestamps are
    // treated as current only because they are present in the newest snapshot.
    $sql = "
        SELECT
            airport_code,
            event_type,
            reason,
            avg_delay,
            max_delay,
            faa_start_time,
            faa_end_time,
            received_at
        FROM faa_airport_advisories
        WHERE received_at = :latest_received
          AND airport_code IN ('BWI','DCA','IAD','PHL','JFK','EWR','LGA','CLT')
          AND (
                faa_start_time IS NULL
                OR faa_start_time = '0000-00-00 00:00:00'
                OR faa_start_time <= DATE_ADD(NOW(), INTERVAL 6 HOUR)
              )
          AND (
                faa_end_time IS NULL
                OR faa_end_time = '0000-00-00 00:00:00'
                OR faa_end_time >= NOW()
              )
        ORDER BY
            CASE
                WHEN faa_start_time IS NOT NULL
                 AND faa_start_time <> '0000-00-00 00:00:00'
                 AND faa_start_time > NOW() THEN 1
                ELSE 0
            END ASC,
            faa_start_time ASC,
            airport_code ASC,
            event_type ASC,
            reason ASC
    ";

    $statement = db()->prepare($sql);
    $statement->execute(['latest_received' => $latestReceived]);
    $rows = $statement->fetchAll();

    foreach ($rows as &$row) {
        foreach (['faa_start_time', 'faa_end_time'] as $dateField) {
            if (isset($row[$dateField]) && preg_match('/^0{4}-0{2}-0{2}/', (string)$row[$dateField])) {
                $row[$dateField] = null;
            }
        }
    }
    unset($row);

    return $rows;
});
