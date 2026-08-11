<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $pdo = db();

    $sql = "SELECT
                rc_guid,
                object_id,
                road_name,
                closure_type,
                closure_summary,
                comments,
                jurisdiction,
                county_fips,
                zipcode,
                cross_street_1,
                cross_street_2,
                direction,
                lanes,
                type_summary,
                closure_start_utc,
                closure_end_utc,
                source_created_utc,
                source_edited_utc,
                latitude,
                longitude,
                construction_flag,
                debris_flag,
                fire_flag,
                water_flag,
                hazmat_flag,
                ice_flag,
                parade_flag,
                snow_flag,
                special_flag,
                trees_flag,
                accident_flag,
                weather_flag,
                wire_flag,
                other_flag,
                farmers_flag,
                block_flag,
                creator,
                editor,
                poll_id,
                current_status,
                first_seen_at,
                last_seen_at,
                status_changed_at,
                removed_at,
                source_polled_at
            FROM md_road_closures_current
            WHERE current_status = 'ACTIVE'
              AND (closure_end_utc IS NULL OR closure_end_utc >= UTC_TIMESTAMP() - INTERVAL 1 HOUR)
            ORDER BY
                CASE
                    WHEN accident_flag = 1 OR hazmat_flag = 1 OR fire_flag = 1 THEN 1
                    WHEN water_flag = 1 OR weather_flag = 1 OR snow_flag = 1 OR ice_flag = 1 THEN 2
                    WHEN construction_flag = 1 THEN 3
                    ELSE 4
                END,
                COALESCE(closure_start_utc, first_seen_at) DESC,
                road_name";

    $rows = $pdo->query($sql)->fetchAll();
    $summary = [
        'total' => count($rows),
        'incident' => 0,
        'weather' => 0,
        'construction' => 0,
        'event' => 0,
        'other' => 0,
        'latest_poll' => null,
    ];

    foreach ($rows as &$row) {
        foreach (['latitude','longitude'] as $field) {
            if ($row[$field] !== null) $row[$field] = (float)$row[$field];
        }
        foreach (['construction_flag','debris_flag','fire_flag','water_flag','hazmat_flag','ice_flag','parade_flag','snow_flag','special_flag','trees_flag','accident_flag','weather_flag','wire_flag','other_flag','farmers_flag','block_flag'] as $field) {
            $row[$field] = (int)$row[$field];
        }

        if ($row['accident_flag'] || $row['hazmat_flag'] || $row['fire_flag'] || $row['debris_flag'] || $row['trees_flag'] || $row['wire_flag']) {
            $category = 'INCIDENT';
            $summary['incident']++;
        } elseif ($row['water_flag'] || $row['weather_flag'] || $row['snow_flag'] || $row['ice_flag']) {
            $category = 'WEATHER';
            $summary['weather']++;
        } elseif ($row['construction_flag']) {
            $category = 'CONSTRUCTION';
            $summary['construction']++;
        } elseif ($row['parade_flag'] || $row['special_flag'] || $row['farmers_flag']) {
            $category = 'EVENT';
            $summary['event']++;
        } else {
            $category = 'OTHER';
            $summary['other']++;
        }
        $row['dashboard_category'] = $category;

        $poll = $row['source_polled_at'] ?: $row['last_seen_at'];
        if ($poll && (!$summary['latest_poll'] || $poll > $summary['latest_poll'])) {
            $summary['latest_poll'] = $poll;
        }
    }
    unset($row);

    return [
        'timezone' => 'UTC',
        'display_timezone' => 'America/New_York',
        'summary' => $summary,
        'closures' => $rows,
    ];
});
