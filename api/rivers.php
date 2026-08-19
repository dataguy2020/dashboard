<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $pdo = db();

    $sql = "SELECT
                g.gauge_id,
                g.state_code,
                COALESCE(NULLIF(g.station_name, ''), NULLIF(g.gauge_name, ''), g.gauge_id) AS station_name,
                g.gauge_name,
                g.waterbody_name,
                g.county_name,
                g.wfo,
                g.latitude,
                g.longitude,
                g.action_stage,
                g.minor_stage,
                g.moderate_stage,
                g.major_stage,
                g.record_stage,
                COALESCE(c.observed_time, DATE_FORMAT(c.observed_at, '%Y-%m-%d %H:%i:%s')) AS observed_time,
                COALESCE(c.observed_stage, c.stage_value) AS observed_stage,
                COALESCE(c.observed_flow, c.flow_value) AS observed_flow,
                COALESCE(c.forecast_time, DATE_FORMAT(c.forecast_at, '%Y-%m-%d %H:%i:%s')) AS forecast_time,
                c.forecast_stage,
                c.forecast_flow,
                UPPER(REPLACE(COALESCE(NULLIF(c.flood_category, ''), 'NOT DEFINED'), '_', ' ')) AS flood_category,
                c.trend,
                c.source_polled_at,
                g.last_seen_at
            FROM nwps_gauges g
            LEFT JOIN nwps_stageflow_current c ON c.gauge_id = g.gauge_id
            WHERE g.state_code IN ('PA','MD','VA','WV','DC','DE')
              AND g.active = 1
              AND g.active_flag = 1
            ORDER BY
                CASE UPPER(REPLACE(COALESCE(c.flood_category, ''), '_', ' '))
                    WHEN 'MAJOR' THEN 1
                    WHEN 'MODERATE' THEN 2
                    WHEN 'MINOR' THEN 3
                    WHEN 'ACTION' THEN 4
                    WHEN 'NO FLOODING' THEN 5
                    ELSE 6
                END,
                station_name";

    $rows = $pdo->query($sql)->fetchAll();
    $historyByGauge = [];

    try {
        $historySql = "SELECT
                           gauge_id,
                           record_type,
                           COALESCE(valid_time, observed_at, forecast_at) AS valid_time,
                           observed_at,
                           forecast_at,
                           stage_value,
                           flow_value,
                           forecast_stage,
                           forecast_flow
                       FROM nwps_stageflow_history
                       WHERE COALESCE(valid_time, observed_at, forecast_at) >= UTC_TIMESTAMP() - INTERVAL 7 DAY
                       ORDER BY gauge_id, COALESCE(valid_time, observed_at, forecast_at) DESC";
        foreach ($pdo->query($historySql)->fetchAll() as $historyRow) {
            $gaugeId = (string)$historyRow['gauge_id'];
            if (!isset($historyByGauge[$gaugeId])) {
                $historyByGauge[$gaugeId] = [];
            }
            if (count($historyByGauge[$gaugeId]) < 24) {
                foreach (['stage_value','flow_value','forecast_stage','forecast_flow'] as $field) {
                    if ($historyRow[$field] !== null) {
                        $historyRow[$field] = (float)$historyRow[$field];
                    }
                }
                $historyByGauge[$gaugeId][] = $historyRow;
            }
        }
    } catch (Throwable $ignored) {
        // Current gauge data remains available if the optional history query fails.
    }

    $summary = [
        'total' => count($rows),
        'major' => 0,
        'moderate' => 0,
        'minor' => 0,
        'action' => 0,
        'no_flooding' => 0,
        'other' => 0,
        'latest_poll' => null,
    ];

    foreach ($rows as &$row) {
        $category = strtoupper(trim((string)($row['flood_category'] ?? 'NOT DEFINED')));
        $key = match ($category) {
            'MAJOR' => 'major',
            'MODERATE' => 'moderate',
            'MINOR' => 'minor',
            'ACTION' => 'action',
            'NO FLOODING' => 'no_flooding',
            default => 'other',
        };
        $summary[$key]++;

        foreach (['observed_stage','observed_flow','forecast_stage','forecast_flow','action_stage','minor_stage','moderate_stage','major_stage','record_stage','latitude','longitude'] as $field) {
            if ($row[$field] !== null) {
                $row[$field] = (float)$row[$field];
            }
        }

        $row['history'] = $historyByGauge[(string)$row['gauge_id']] ?? [];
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
        'gauges' => $rows,
    ];
});
