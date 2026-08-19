# NWS alert-map geometry resolution

## Implemented priority

`api/alert_map.php` resolves only authoritative NWS geometry, in this order:

1. `weather_alerts.geometry_geojson` (`NWS_WARNING`)
2. `weather_alerts.resolved_geometry_geojson` (`resolved_geometry_source`, or `NWS_RESOLVED` when the stored source is blank)
3. Exact `affected_zones_json` URL matches to `nws_alert_zones.source_url` (`NWS_ZONE`), then—only when that URL has no valid cached geometry—the terminal NWS zone ID is matched to `nws_alert_zones.zone_id`. This resolves canonical marine cache rows such as `marine/ANZ533` when an alert supplies `forecast/ANZ533`.
4. Exact NWS UGC values under a `UGC` key in `geocode_json`, matched to `nws_alert_zones.zone_id` (`NWS_UGC`)

The resolver accepts only `Polygon`, `MultiPolygon`, and `GeometryCollection`. Invalid JSON or incomplete geometries are logged and the next source is attempted. An alert with no valid authoritative result is intentionally absent from the map response and remains available through the normal textual alerts API.

The map endpoint is read-only. It does not update `resolved_geometry_geojson` during a normal GET request. Persisting resolved geometry belongs in ingestion or a dedicated backfill process, not a dashboard map render.

## Performance and safety

The endpoint first obtains the dashboard's existing active alert IDs from `current_weather_alert_groups()`. It parses all needed URLs and UGC IDs, then performs one bulk query against `nws_alert_zones`; there is no query per alert or zone. URL lookup retains the `utf8mb4_uca1400_ai_ci` collation workaround. All values are bound query parameters. No browser request is made to `api.weather.gov`.

Duplicate zone references are suppressed by `zone_id`. UGC codes are constrained to exact `AA(C|Z)NNN` identifiers supplied under an NWS `UGC` key. The resolver never derives a boundary from `area_desc` or substitutes county and forecast-zone UGCs.

## Diagnostic SQL

For SQL diagnostics, set `@now_et` to the same Eastern wall-clock instant used by the application. The application itself remains authoritative for the detailed CAP status/revision filtering.

```sql
SET @now_et = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'America/New_York');

WITH active_alerts AS (
  SELECT *
  FROM weather_alerts
  WHERE (STATUS IS NULL OR UPPER(STATUS) IN ('ACTUAL', 'ACTIVE'))
    AND (COALESCE(ends, expires) IS NULL OR COALESCE(ends, expires) > @now_et)
),
affected_zone_matches AS (
  SELECT DISTINCT wa.alert_id
  FROM active_alerts wa
  JOIN JSON_TABLE(
    COALESCE(wa.affected_zones_json, JSON_ARRAY()), '$[*]'
    COLUMNS(zone_url VARCHAR(500) PATH '$')
  ) jt
  JOIN nws_alert_zones naz
    ON naz.source_url COLLATE utf8mb4_uca1400_ai_ci =
       jt.zone_url COLLATE utf8mb4_uca1400_ai_ci
  WHERE naz.geometry_geojson IS NOT NULL AND JSON_VALID(naz.geometry_geojson)
    AND JSON_UNQUOTE(JSON_EXTRACT(naz.geometry_geojson, '$.type')) IN ('Polygon', 'MultiPolygon', 'GeometryCollection')
),
ugc_zone_matches AS (
  SELECT DISTINCT wa.alert_id
  FROM active_alerts wa
  JOIN JSON_TABLE(
    COALESCE(wa.geocode_json, JSON_OBJECT()), '$.UGC[*]'
    COLUMNS(zone_id VARCHAR(16) PATH '$')
  ) jt
  JOIN nws_alert_zones naz
    ON naz.zone_id COLLATE utf8mb4_uca1400_ai_ci =
       UPPER(jt.zone_id) COLLATE utf8mb4_uca1400_ai_ci
  WHERE UPPER(jt.zone_id) REGEXP '^[A-Z]{2}[CZ][0-9]{3}$'
    AND naz.geometry_geojson IS NOT NULL AND JSON_VALID(naz.geometry_geojson)
)
SELECT
  COUNT(*) AS active_alerts,
  SUM(geometry_geojson IS NOT NULL AND JSON_VALID(geometry_geojson) AND JSON_UNQUOTE(JSON_EXTRACT(geometry_geojson, '$.type')) IN ('Polygon', 'MultiPolygon', 'GeometryCollection')) AS direct_geometry,
  SUM(resolved_geometry_geojson IS NOT NULL AND JSON_VALID(resolved_geometry_geojson) AND JSON_UNQUOTE(JSON_EXTRACT(resolved_geometry_geojson, '$.type')) IN ('Polygon', 'MultiPolygon', 'GeometryCollection')) AS resolved_geometry,
  SUM(alert_id IN (SELECT alert_id FROM affected_zone_matches)) AS affected_zone_resolvable,
  SUM(alert_id IN (SELECT alert_id FROM ugc_zone_matches)) AS ugc_resolvable,
  SUM(
    NOT (geometry_geojson IS NOT NULL AND JSON_VALID(geometry_geojson) AND JSON_UNQUOTE(JSON_EXTRACT(geometry_geojson, '$.type')) IN ('Polygon', 'MultiPolygon', 'GeometryCollection'))
    AND NOT (resolved_geometry_geojson IS NOT NULL AND JSON_VALID(resolved_geometry_geojson) AND JSON_UNQUOTE(JSON_EXTRACT(resolved_geometry_geojson, '$.type')) IN ('Polygon', 'MultiPolygon', 'GeometryCollection'))
    AND alert_id NOT IN (SELECT alert_id FROM affected_zone_matches)
    AND alert_id NOT IN (SELECT alert_id FROM ugc_zone_matches)
  ) AS unmappable
FROM active_alerts;
```

Remaining unmappable active alerts:

```sql
SET @now_et = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'America/New_York');
SELECT alert_id, EVENT, area_desc, affected_zones_json, geocode_json
FROM weather_alerts
WHERE (STATUS IS NULL OR UPPER(STATUS) IN ('ACTUAL', 'ACTIVE'))
  AND (COALESCE(ends, expires) IS NULL OR COALESCE(ends, expires) > @now_et)
  AND (geometry_geojson IS NULL OR NOT JSON_VALID(geometry_geojson) OR JSON_UNQUOTE(JSON_EXTRACT(geometry_geojson, '$.type')) NOT IN ('Polygon', 'MultiPolygon', 'GeometryCollection'))
  AND (resolved_geometry_geojson IS NULL OR NOT JSON_VALID(resolved_geometry_geojson) OR JSON_UNQUOTE(JSON_EXTRACT(resolved_geometry_geojson, '$.type')) NOT IN ('Polygon', 'MultiPolygon', 'GeometryCollection'))
ORDER BY ends, EVENT, alert_id;
```

Use the first query's exact fallback joins when reviewing the final list; the second query is intentionally broad so cache gaps and malformed source values can be inspected.

## Optional NiFi UGC cache discovery

The currently stored NWS payloads use `{"UGC":["MDC017","MDZ014"]}`. If the `NWSAlertZoneGeoCache` process group needs to discover cache misses present only in `geocode_json`, use this read-only query as an additional source. It generates NWS zone URLs only for validated county (`C`) and forecast/public (`Z`) UGCs.

```sql
SELECT DISTINCT
  UPPER(jt.ugc) AS zone_id,
  CASE SUBSTRING(UPPER(jt.ugc), 3, 1)
    WHEN 'C' THEN 'county'
    WHEN 'Z' THEN 'forecast'
  END AS zone_type,
  CASE SUBSTRING(UPPER(jt.ugc), 3, 1)
    WHEN 'C' THEN CONCAT('https://api.weather.gov/zones/county/', UPPER(jt.ugc))
    WHEN 'Z' THEN CONCAT('https://api.weather.gov/zones/forecast/', UPPER(jt.ugc))
  END AS source_url
FROM weather_alerts wa
JOIN JSON_TABLE(
  COALESCE(wa.geocode_json, JSON_OBJECT()), '$.UGC[*]'
  COLUMNS(ugc VARCHAR(16) PATH '$')
) jt
LEFT JOIN nws_alert_zones naz
  ON naz.zone_id COLLATE utf8mb4_uca1400_ai_ci =
     UPPER(jt.ugc) COLLATE utf8mb4_uca1400_ai_ci
WHERE UPPER(jt.ugc) REGEXP '^[A-Z]{2}[CZ][0-9]{3}$'
  AND naz.zone_id IS NULL;
```

This is a NiFi input query only; the existing cache flow remains responsible for retrieving NWS GeoJSON and upserting `nws_alert_zones`.


## Marine geometry diagnostic

The following lists marine alerts that have neither direct NWS geometry nor a cached canonical zone geometry reachable through the terminal affected-zone ID or UGC. It does not create a boundary.

```sql
SELECT wa.alert_id, wa.EVENT, wa.area_desc, wa.affected_zones_json, wa.geocode_json
FROM weather_alerts wa
WHERE (wa.EVENT LIKE '%Marine%' OR wa.affected_zones_json LIKE '%ANZ%' OR wa.geocode_json LIKE '%ANZ%')
  AND (wa.geometry_geojson IS NULL OR TRIM(wa.geometry_geojson) = '')
  AND NOT EXISTS (
    SELECT 1
    FROM nws_alert_zones naz
    WHERE naz.zone_id COLLATE utf8mb4_uca1400_ai_ci IN (
      SELECT UPPER(SUBSTRING_INDEX(jt.zone_url, '/', -1))
      FROM JSON_TABLE(COALESCE(wa.affected_zones_json, JSON_ARRAY()), '$[*]'
        COLUMNS(zone_url VARCHAR(500) PATH '$')) jt
      UNION
      SELECT UPPER(jg.ugc)
      FROM JSON_TABLE(COALESCE(wa.geocode_json, JSON_OBJECT()), '$.UGC[*]'
        COLUMNS(ugc VARCHAR(16) PATH '$')) jg
    )
  )
ORDER BY wa.sent DESC;
```
