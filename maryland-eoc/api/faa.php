<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $airports = "'BWI','DCA','IAD','PHL','JFK','EWR','LGA','CLT'";
    $detailColumns = "
            NULLIF(TRIM(ground_stop_period_raw), '') AS ground_stop_period_raw,
            NULLIF(ground_stop_start_utc, '0000-00-00 00:00:00') AS ground_stop_start_utc,
            NULLIF(ground_stop_end_utc, '0000-00-00 00:00:00') AS ground_stop_end_utc,
            NULLIF(TRIM(dep_facilities_included), '') AS dep_facilities_included,
            previous_total_delay,
            previous_max_delay,
            previous_avg_delay,
            new_total_delay,
            new_max_delay,
            new_avg_delay,
            NULLIF(TRIM(probability_extension), '') AS probability_extension,
            NULLIF(TRIM(impacting_condition), '') AS impacting_condition,
            NULLIF(TRIM(faa_comments), '') AS faa_comments,
            NULLIF(TRIM(raw_advisory), '') AS raw_advisory,
    ";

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
            {$detailColumns}
            NULLIF(faa_start_time, '0000-00-00 00:00:00') AS faa_start_time,
            NULLIF(TRIM(faa_start_time_raw), '') AS faa_start_time_raw,
            NULLIF(faa_end_time, '0000-00-00 00:00:00') AS faa_end_time,
            NULLIF(TRIM(faa_end_time_raw), '') AS faa_end_time_raw,
            active, first_seen_at, last_seen_at, cleared_at,
            last_seen_at AS received_at,
            'current' AS record_area
        FROM faa_airport_current_status
        WHERE airport_code IN ($airports) AND active = 1
        ORDER BY airport_code ASC, last_seen_at DESC
    ";
    $current = db()->query($currentSql)->fetchAll();

    $days = max(1, min(365, (int)($_GET['history_days'] ?? 30)));
    $limit = max(25, min(1000, (int)($_GET['history_limit'] ?? 300)));
    $historySql = "
        SELECT
            id, airport_code,
            COALESCE(NULLIF(TRIM(event_type), ''),
                CASE WHEN NULLIF(TRIM(avg_delay), '') IS NOT NULL
                       OR NULLIF(TRIM(max_delay), '') IS NOT NULL
                     THEN 'Airport Delay Advisory' ELSE 'FAA Advisory' END
            ) AS event_type,
            NULLIF(TRIM(reason), '') AS reason,
            NULLIF(TRIM(avg_delay), '') AS avg_delay,
            NULLIF(TRIM(max_delay), '') AS max_delay,
            {$detailColumns}
            NULLIF(faa_start_time, '0000-00-00 00:00:00') AS faa_start_time,
            NULLIF(TRIM(faa_start_time_raw), '') AS faa_start_time_raw,
            NULLIF(faa_end_time, '0000-00-00 00:00:00') AS faa_end_time,
            NULLIF(TRIM(faa_end_time_raw), '') AS faa_end_time_raw,
            observed_active, received_at,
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

    return ['current'=>$current,'history'=>$history,'meta'=>[
        'current_count'=>count($current),'history_count'=>count($history),
        'history_days'=>$days,'aviation_time_zone'=>'UTC/Zulu','generated_at'=>gmdate('c')
    ]];
});
