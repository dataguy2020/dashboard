<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $airports = "'BWI','DCA','IAD','PHL','JFK','EWR','LGA','CLT'";

    $currentSql = "
        SELECT
            airport_code,
            COALESCE(NULLIF(TRIM(event_type), ''),
                CASE WHEN NULLIF(TRIM(avg_delay), '') IS NOT NULL
                       OR NULLIF(TRIM(max_delay), '') IS NOT NULL
                     THEN 'Airport Delay Advisory' ELSE 'FAA Advisory' END
            ) AS event_type,
            NULLIF(TRIM(reason), '') AS reason,
            NULLIF(TRIM(avg_delay), '') AS avg_delay,
            NULLIF(TRIM(max_delay), '') AS max_delay,
            NULLIF(faa_start_time, '0000-00-00 00:00:00') AS faa_start_time,
            NULLIF(TRIM(faa_start_time_raw), '') AS faa_start_time_raw,
            NULLIF(faa_end_time, '0000-00-00 00:00:00') AS faa_end_time,
            NULLIF(TRIM(faa_end_time_raw), '') AS faa_end_time_raw,
            active,
            first_seen_at,
            last_seen_at,
            cleared_at,
            last_seen_at AS received_at,
            'current' AS record_area
        FROM faa_airport_current_status
        WHERE airport_code IN ($airports)
          AND active = 1
        ORDER BY airport_code ASC, last_seen_at DESC
    ";
    $current = db()->query($currentSql)->fetchAll();

    $days = isset($_GET['history_days']) ? (int)$_GET['history_days'] : 30;
    $days = max(1, min(365, $days));
    $limit = isset($_GET['history_limit']) ? (int)$_GET['history_limit'] : 300;
    $limit = max(25, min(1000, $limit));

    $historySql = "
        SELECT
            id,
            airport_code,
            COALESCE(NULLIF(TRIM(event_type), ''),
                CASE WHEN NULLIF(TRIM(avg_delay), '') IS NOT NULL
                       OR NULLIF(TRIM(max_delay), '') IS NOT NULL
                     THEN 'Airport Delay Advisory' ELSE 'FAA Advisory' END
            ) AS event_type,
            NULLIF(TRIM(reason), '') AS reason,
            NULLIF(TRIM(avg_delay), '') AS avg_delay,
            NULLIF(TRIM(max_delay), '') AS max_delay,
            NULLIF(faa_start_time, '0000-00-00 00:00:00') AS faa_start_time,
            NULLIF(TRIM(faa_start_time_raw), '') AS faa_start_time_raw,
            NULLIF(faa_end_time, '0000-00-00 00:00:00') AS faa_end_time,
            NULLIF(TRIM(faa_end_time_raw), '') AS faa_end_time_raw,
            observed_active,
            received_at,
            'history' AS record_area
        FROM faa_airport_advisories
        WHERE airport_code IN ($airports)
          AND received_at >= DATE_SUB(NOW(), INTERVAL :history_days DAY)
        ORDER BY received_at DESC, id DESC
        LIMIT $limit
    ";
    $statement = db()->prepare($historySql);
    $statement->bindValue(':history_days', $days, PDO::PARAM_INT);
    $statement->execute();
    $history = $statement->fetchAll();

    return [
        'current' => $current,
        'history' => $history,
        'meta' => [
            'current_count' => count($current),
            'history_count' => count($history),
            'history_days' => $days,
            'generated_at' => gmdate('c'),
        ],
    ];
});
