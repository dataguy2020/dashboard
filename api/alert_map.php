<?php
declare(strict_types=1);

// Regional NWS zone geometry can exceed the default PHP-FPM request memory limit.
ini_set('memory_limit', '256M');
set_time_limit(60);

require __DIR__ . '/../config.php';
require __DIR__ . '/alerts_data.php';

function alert_map_geometry_is_complete(array $geometry): bool
{
    $type = $geometry['type'] ?? null;
    if (!in_array($type, ['Polygon', 'MultiPolygon', 'GeometryCollection'], true)) return false;
    if ($type === 'GeometryCollection') {
        if (empty($geometry['geometries']) || !is_array($geometry['geometries'])) return false;
        foreach ($geometry['geometries'] as $child) if (!is_array($child) || !alert_map_geometry_is_complete($child)) return false;
        return true;
    }
    $hasPosition = false;
    $scan = static function (mixed $value) use (&$scan, &$hasPosition): void {
        if (!is_array($value) || $hasPosition) return;
        if (count($value) >= 2 && is_numeric($value[0] ?? null) && is_numeric($value[1] ?? null)) { $hasPosition = true; return; }
        foreach ($value as $child) $scan($child);
    };
    $scan($geometry['coordinates'] ?? null);
    return $hasPosition;
}

function alert_map_geometry(mixed $json, string $context): ?array
{
    if (!is_string($json) || trim($json) === '') return null;
    $geometry = json_decode($json, true);
    if (!is_array($geometry) || !alert_map_geometry_is_complete($geometry)) {
        error_log('Skipping malformed or incomplete NWS alert geometry: ' . $context);
        return null;
    }
    return $geometry;
}

function alert_map_url_key(string $url): string
{
    return strtolower(trim($url));
}

/** Extract a canonical NWS zone identifier from a validated zone URL. */
function alert_map_zone_id_from_url(string $url): ?string
{
    $path = parse_url($url, PHP_URL_PATH);
    $zoneId = strtoupper(basename(is_string($path) ? $path : ''));
    return preg_match('/^[A-Z]{2}[A-Z][0-9]{3}$/', $zoneId) ? $zoneId : null;
}

/** @return list<string> Exact UGC values supplied by NWS below a UGC key. */
function alert_map_ugc_codes(mixed $json, string $context): array
{
    if (!is_string($json) || trim($json) === '') return [];
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        error_log('Skipping malformed NWS alert geocode JSON: ' . $context);
        return [];
    }
    $values = [];
    $collect = static function (mixed $node, bool $withinUgc = false) use (&$collect, &$values): void {
        if (is_array($node)) {
            foreach ($node as $key => $value) {
                $collect($value, $withinUgc || (is_string($key) && strtoupper($key) === 'UGC'));
            }
        } elseif ($withinUgc && is_string($node)) {
            $values[] = $node;
        }
    };
    $collect($decoded);
    $codes = [];
    foreach ($values as $value) {
        if (preg_match_all('/\b([A-Z]{2}[CZ][0-9]{3})\b/', strtoupper($value), $matches)) {
            foreach ($matches[1] as $code) $codes[$code] = $code;
        }
    }
    return array_values($codes);
}

/** @return array{zone_id:mixed,zone_type:mixed,zone_name:mixed,geometry:array}|null */
function alert_map_zone_geometry(array $zone, string $context): ?array
{
    $geometry = alert_map_geometry($zone['geometry_geojson'] ?? null, $context . '/' . ($zone['zone_id'] ?? 'unknown'));
    if (!$geometry) return null;
    return ['zone_id' => $zone['zone_id'], 'zone_type' => $zone['zone_type'], 'zone_name' => $zone['zone_name'], 'geometry' => $geometry];
}

if (!defined('ALERT_MAP_LIBRARY_ONLY')) safe_endpoint(static function (): array {
    $pdo = db();
    $ids = [];
    foreach (current_weather_alert_groups($pdo)['groups'] as $group) {
        foreach (($group['alert_ids'] ?? []) as $id) if (is_string($id) && $id !== '') $ids[$id] = $id;
    }
    if (!$ids) return ['alerts' => [], 'geometry_count' => 0];

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sql = 'SELECT alert_id,EVENT event,headline,description,severity,certainty,urgency,area_desc,status,message_type,response,sender,sender_name,effective,onset,expires,ends,instruction,geometry_geojson,resolved_geometry_geojson,resolved_geometry_source,affected_zones_json,geocode_json FROM weather_alerts WHERE alert_id IN (' . $placeholders . ')';
    $query = $pdo->prepare($sql); $query->execute(array_values($ids)); $rows = $query->fetchAll();

    $candidates = []; $zoneUrls = []; $zoneIds = [];
    foreach ($rows as $row) {
        $alertId = (string)$row['alert_id'];
        $direct = alert_map_geometry($row['geometry_geojson'] ?? null, $alertId . '/direct');
        $resolved = $direct ? null : alert_map_geometry($row['resolved_geometry_geojson'] ?? null, $alertId . '/resolved');
        $urls = []; $ugcs = [];
        if (!$direct && !$resolved) {
            $decodedUrls = json_decode((string)($row['affected_zones_json'] ?? ''), true);
            if (is_array($decodedUrls)) {
                foreach ($decodedUrls as $url) if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
                    $url = trim($url); $urls[alert_map_url_key($url)] = $url; $zoneUrls[alert_map_url_key($url)] = $url; if ($zoneId = alert_map_zone_id_from_url($url)) $zoneIds[$zoneId] = $zoneId;
                }
            } elseif (trim((string)($row['affected_zones_json'] ?? '')) !== '') error_log('Skipping malformed NWS affected zones JSON: ' . $alertId);
            foreach (alert_map_ugc_codes($row['geocode_json'] ?? null, $alertId) as $ugc) { $ugcs[$ugc] = $ugc; $zoneIds[$ugc] = $ugc; }
        }
        $candidates[$alertId] = ['direct' => $direct, 'resolved' => $resolved, 'urls' => array_values($urls), 'ugcs' => array_values($ugcs), 'zone_ids' => array_values(array_filter(array_map('alert_map_zone_id_from_url', array_values($urls))))];
    }

    $zonesByUrl = []; $zonesById = []; $where = []; $params = [];
    if ($zoneUrls) {
        $where[] = 'source_url COLLATE utf8mb4_uca1400_ai_ci IN (' . implode(',', array_fill(0, count($zoneUrls), '?')) . ')';
        array_push($params, ...array_values($zoneUrls));
    }
    if ($zoneIds) {
        $where[] = 'zone_id IN (' . implode(',', array_fill(0, count($zoneIds), '?')) . ')';
        array_push($params, ...array_values($zoneIds));
    }
    if ($where) {
        $zoneSql = 'SELECT zone_id,zone_type,zone_name,source_url,geometry_geojson FROM nws_alert_zones WHERE ' . implode(' OR ', $where);
        $zoneQuery = $pdo->prepare($zoneSql); $zoneQuery->execute($params);
        foreach ($zoneQuery->fetchAll() as $zone) {
            $url = trim((string)($zone['source_url'] ?? ''));
            if ($url !== '') $zonesByUrl[alert_map_url_key($url)][] = $zone;
            $zoneId = strtoupper(trim((string)($zone['zone_id'] ?? '')));
            if ($zoneId !== '') $zonesById[$zoneId][] = $zone;
        }
    }

    $alerts = []; $geometryCount = 0;
    foreach ($rows as $row) {
        $alertId = (string)$row['alert_id']; $candidate = $candidates[$alertId];
        $item = ['alert_id' => $row['alert_id'], 'event' => $row['event'], 'headline' => $row['headline'], 'description' => $row['description'], 'severity' => $row['severity'], 'certainty' => $row['certainty'], 'urgency' => $row['urgency'], 'area_desc' => $row['area_desc'], 'status' => $row['status'], 'message_type' => $row['message_type'], 'response' => $row['response'], 'sender' => $row['sender'], 'sender_name' => $row['sender_name'], 'effective' => $row['effective'] ?: $row['onset'], 'expires' => $row['ends'] ?: $row['expires'], 'instruction' => $row['instruction'], 'geometry_source' => null, 'geometries' => []];
        if ($candidate['direct']) {
            $item['geometry_source'] = 'NWS_WARNING'; $item['geometries'][] = ['geometry' => $candidate['direct']];
        } elseif ($candidate['resolved']) {
            $item['geometry_source'] = trim((string)($row['resolved_geometry_source'] ?? '')) ?: 'NWS_RESOLVED'; $item['geometries'][] = ['geometry' => $candidate['resolved']];
        } else {
            $seen = [];
            foreach ($candidate['urls'] as $url) {
                $resolvedUrl = false;
                foreach ($zonesByUrl[alert_map_url_key($url)] ?? [] as $zone) {
                    $zoneId = strtoupper(trim((string)($zone['zone_id'] ?? '')));
                    if ($zoneId !== '' && isset($seen[$zoneId])) continue;
                    if ($geometry = alert_map_zone_geometry($zone, $alertId . '/affected-zone')) { $item['geometries'][] = $geometry; $resolvedUrl = true; if ($zoneId !== '') $seen[$zoneId] = true; }
                }
                if (!$resolvedUrl && ($fallbackId = alert_map_zone_id_from_url($url))) foreach ($zonesById[$fallbackId] ?? [] as $zone) {
                    $zoneId = strtoupper(trim((string)($zone['zone_id'] ?? '')));
                    if ($zoneId !== '' && isset($seen[$zoneId])) continue;
                    if ($geometry = alert_map_zone_geometry($zone, $alertId . '/affected-zone-id')) { $item['geometries'][] = $geometry; if ($zoneId !== '') $seen[$zoneId] = true; }
                }
            }
            if ($item['geometries']) $item['geometry_source'] = 'NWS_ZONE';
            else {
                foreach ($candidate['ugcs'] as $ugc) foreach ($zonesById[$ugc] ?? [] as $zone) {
                    $zoneId = strtoupper(trim((string)($zone['zone_id'] ?? '')));
                    if ($zoneId !== '' && isset($seen[$zoneId])) continue;
                    if ($geometry = alert_map_zone_geometry($zone, $alertId . '/ugc')) { $item['geometries'][] = $geometry; if ($zoneId !== '') $seen[$zoneId] = true; }
                }
                if ($item['geometries']) $item['geometry_source'] = 'NWS_UGC';
            }
        }
        if ($item['geometries']) { $geometryCount += count($item['geometries']); $alerts[] = $item; }
    }
    return ['alerts' => $alerts, 'geometry_count' => $geometryCount];
});
