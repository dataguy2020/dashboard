<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

try {
    $pdo = db();
    $action = $_GET['action'] ?? 'summary';

    if ($action === 'summary') {
        $summary = $pdo->query("
            SELECT
                COUNT(*) AS attraction_count,
                SUM(operating_status = 'OPERATING') AS operating_count,
                SUM(operating_status IN ('DOWN','TEMPORARILY_CLOSED')) AS down_count,
                SUM(operating_status IN ('CLOSED','REFURBISHMENT')) AS closed_count,
                ROUND(AVG(standby_wait_minutes), 1) AS average_wait,
                MAX(standby_wait_minutes) AS longest_wait,
                MAX(source_polled_at) AS latest_poll
            FROM disney_live_current
        ")->fetch();

        $parks = $pdo->query("
            SELECT
                p.park_entity_id,
                p.park_name,
                COUNT(c.entity_id) AS attraction_count,
                SUM(c.operating_status = 'OPERATING') AS operating_count,
                SUM(c.operating_status IN ('DOWN','TEMPORARILY_CLOSED')) AS down_count,
                ROUND(AVG(c.standby_wait_minutes), 1) AS average_wait,
                MAX(c.standby_wait_minutes) AS longest_wait,
                MAX(c.source_polled_at) AS latest_poll
            FROM disney_parks p
            LEFT JOIN disney_live_current c ON c.park_entity_id = p.park_entity_id
            GROUP BY p.park_entity_id, p.park_name
            ORDER BY p.park_name
        ")->fetchAll();

        $topWaits = $pdo->query("
            SELECT entity_id, park_entity_id, entity_name, operating_status,
                   standby_wait_minutes, single_rider_wait_minutes, source_polled_at
            FROM disney_live_current
            WHERE standby_wait_minutes IS NOT NULL
            ORDER BY standby_wait_minutes DESC
            LIMIT 10
        ")->fetchAll();

        json_response(['ok' => true, 'summary' => $summary, 'parks' => $parks, 'top_waits' => $topWaits]);
    }

    if ($action === 'parks') {
        $rows = $pdo->query("
            SELECT park_entity_id, park_name, timezone_name, latitude, longitude, last_polled_at
            FROM disney_parks
            ORDER BY park_name
        ")->fetchAll();
        json_response(['ok' => true, 'parks' => $rows]);
    }

    if ($action === 'attractions') {
        $park = trim((string)($_GET['park'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $search = trim((string)($_GET['search'] ?? ''));
        $limit = clamp_int($_GET['limit'] ?? 250, 1, 1000, 250);

        $where = [];
        $params = [];
        if ($park !== '') {
            $where[] = 'c.park_entity_id = :park';
            $params['park'] = $park;
        }
        if ($status !== '') {
            $where[] = 'c.operating_status = :status';
            $params['status'] = $status;
        }
        if ($search !== '') {
            $where[] = 'c.entity_name LIKE :search';
            $params['search'] = '%' . $search . '%';
        }
        $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $pdo->prepare("
            SELECT
                c.entity_id,
                c.park_entity_id,
                p.park_name,
                c.entity_name,
                c.entity_type,
                c.operating_status,
                c.standby_wait_minutes,
                c.single_rider_wait_minutes,
                c.return_start_time,
                c.return_end_time,
                c.return_state,
                c.boarding_group_state,
                c.current_group_start,
                c.current_group_end,
                c.estimated_wait_minutes,
                c.source_updated_at,
                c.source_polled_at
            FROM disney_live_current c
            LEFT JOIN disney_parks p ON p.park_entity_id = c.park_entity_id
            $sqlWhere
            ORDER BY p.park_name, c.standby_wait_minutes DESC, c.entity_name
            LIMIT $limit
        ");
        $stmt->execute($params);
        json_response(['ok' => true, 'attractions' => $stmt->fetchAll()]);
    }

    if ($action === 'trend') {
        $entityId = trim((string)($_GET['entity_id'] ?? ''));
        $parkId = trim((string)($_GET['park_id'] ?? ''));
        $period = allowed_period((string)($_GET['period'] ?? 'daily'));
        $limit = clamp_int($_GET['limit'] ?? 60, 5, 500, 60);
        $cfg = sql_period_config($period);

        $where = [];
        $params = [];
        if ($entityId !== '') {
            $where[] = 'a.entity_id = :entity_id';
            $params['entity_id'] = $entityId;
        }
        if ($parkId !== '') {
            $where[] = 'a.park_entity_id = :park_id';
            $params['park_id'] = $parkId;
        }
        $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $bucketExpr = $period === 'yearly'
            ? "CAST(a.{$cfg['bucket']} AS CHAR)"
            : "DATE_FORMAT(a.{$cfg['bucket']}, '{$cfg['label']}')";

        if ($period === 'hourly') {
            $openPercentageExpr = "
                ROUND(
                    100.0 * SUM(a.open_samples) /
                    NULLIF(SUM(a.sample_count), 0),
                    2
                )
            ";
            $downtimeExpr = "SUM(a.downtime_samples) * 5";
        } else {
            $openPercentageExpr = "ROUND(AVG(a.open_percentage), 2)";
            $downtimeExpr = "SUM(a.downtime_minutes)";
        }

        $stmt = $pdo->prepare("
            SELECT
                $bucketExpr AS bucket_label,
                a.{$cfg['bucket']} AS bucket_value,
                ROUND(
                    SUM(a.avg_wait_minutes * a.sample_count) /
                    NULLIF(SUM(a.sample_count), 0),
                    2
                ) AS avg_wait_minutes,
                MIN(a.min_wait_minutes) AS min_wait_minutes,
                MAX(a.max_wait_minutes) AS max_wait_minutes,
                $openPercentageExpr AS open_percentage,
                $downtimeExpr AS downtime_minutes
            FROM {$cfg['table']} a
            $sqlWhere
            GROUP BY a.{$cfg['bucket']}
            ORDER BY a.{$cfg['bucket']} DESC
            LIMIT $limit
        ");
        $stmt->execute($params);
        $rows = array_reverse($stmt->fetchAll());
        json_response(['ok' => true, 'period' => $period, 'trend' => $rows]);
    }

    if ($action === 'attraction_history') {
        $entityId = trim((string)($_GET['entity_id'] ?? ''));
        $hours = clamp_int($_GET['hours'] ?? 24, 1, 720, 24);
        if ($entityId === '') {
            json_response(['ok' => false, 'error' => 'entity_id is required'], 422);
        }
        $stmt = $pdo->prepare("
            SELECT source_polled_at, operating_status, standby_wait_minutes,
                   single_rider_wait_minutes, estimated_wait_minutes
            FROM disney_live_history
            WHERE entity_id = :entity_id
              AND source_polled_at >= UTC_TIMESTAMP() - INTERVAL $hours HOUR
            ORDER BY source_polled_at
        ");
        $stmt->execute(['entity_id' => $entityId]);
        json_response(['ok' => true, 'history' => $stmt->fetchAll()]);
    }

    if ($action === 'reliability') {
        $days = clamp_int($_GET['days'] ?? 30, 1, 365, 30);
        $stmt = $pdo->query("
            SELECT
                h.entity_id,
                MAX(h.entity_name) AS entity_name,
                MAX(p.park_name) AS park_name,
                COUNT(*) AS samples,
                ROUND(100.0 * SUM(h.operating_status = 'OPERATING') / COUNT(*), 2) AS operating_percentage,
                ROUND(AVG(h.standby_wait_minutes), 1) AS average_wait,
                SUM(h.operating_status IN ('DOWN','TEMPORARILY_CLOSED','REFURBISHMENT')) AS downtime_samples
            FROM disney_live_history h
            LEFT JOIN disney_parks p ON p.park_entity_id = h.park_entity_id
            WHERE h.source_polled_at >= UTC_TIMESTAMP() - INTERVAL $days DAY
            GROUP BY h.entity_id
            HAVING COUNT(*) >= 3
            ORDER BY operating_percentage ASC, downtime_samples DESC, entity_name
            LIMIT 100
        ");
        json_response(['ok' => true, 'days' => $days, 'reliability' => $stmt->fetchAll()]);
    }

    if ($action === 'status_events') {
        $days = clamp_int($_GET['days'] ?? 14, 1, 365, 14);
        $stmt = $pdo->query("
            SELECT
                e.status_event_id,
                e.entity_id,
                e.entity_name,
                p.park_name,
                e.status_value,
                e.event_started_at,
                e.event_ended_at,
                e.last_seen_at,
                e.is_active,
                TIMESTAMPDIFF(
                    MINUTE,
                    e.event_started_at,
                    COALESCE(e.event_ended_at, e.last_seen_at)
                ) AS duration_minutes
            FROM disney_status_events e
            LEFT JOIN disney_parks p ON p.park_entity_id = e.park_entity_id
            WHERE e.event_started_at >= UTC_TIMESTAMP() - INTERVAL $days DAY
            ORDER BY e.is_active DESC, e.event_started_at DESC
            LIMIT 200
        ");
        json_response(['ok' => true, 'events' => $stmt->fetchAll()]);
    }

    if ($action === 'schedules') {
        $days = clamp_int($_GET['days'] ?? 14, 1, 60, 14);
        $stmt = $pdo->query("
            SELECT park_entity_id, park_name, schedule_type, schedule_date,
                   opening_time, closing_time, description, source_polled_at
            FROM disney_park_schedules
            WHERE schedule_date BETWEEN CURDATE() AND CURDATE() + INTERVAL $days DAY
            ORDER BY schedule_date, park_name, opening_time
        ");
        json_response(['ok' => true, 'schedules' => $stmt->fetchAll()]);
    }

    json_response(['ok' => false, 'error' => 'Unknown action'], 404);
} catch (Throwable $e) {
    json_response([
        'ok' => false,
        'error' => $e->getMessage(),
    ], 500);
}
