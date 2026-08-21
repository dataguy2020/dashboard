# NWS Weather-Alert Expansion: New Jersey and New York City

## Goal

Extend the existing official NWS weather-alert pipeline from:

```text
PA, MD, DE, VA, WV, DC
```

to include:

```text
NJ (all New Jersey counties)
NYC (New York City only: Bronx, Kings, New York/Manhattan, Queens, and Richmond/Staten Island)
```

The intended final operational coverage is:

```text
PA, MD, DE, VA, WV, DC, NJ, NYC
```

This document concerns official NWS active alerts, their CAP metadata, and authoritative NWS geometry. It does not create inferred alert polygons or use alert text to manufacture a coverage area.

## Scope decision: New York City is not all of New York State

The NWS active-alert endpoint can be queried with a state code. A request for `area=NY` returns active alerts for the entire state of New York, not only New York City.

Therefore the flow must perform both steps:

1. Poll `NJ` to ingest all New Jersey alerts.
2. Poll `NY` so alerts affecting NYC can be discovered.
3. Retain NY-source alerts only when their official geometry, official zone/UGC reference, or approved jurisdiction mapping intersects the NYC five-borough coverage area.

Do **not** display an alert affecting Buffalo, Albany, Syracuse, or other non-NYC New York jurisdictions merely because it arrived from the `area=NY` request.

## Coverage definition

### New Jersey

Include every New Jersey county and any official NWS marine/forecast zone that overlaps New Jersey waters or the requested regional display boundary.

State/UGC prefixes normally encountered:

```text
NJC  New Jersey county zone
NJZ  New Jersey forecast/public zone
ANZ  Relevant Atlantic and coastal/marine zone
```

Do not use an `ANZ` prefix alone as a blanket inclusion rule. Resolve an `ANZ` zone only when it is referenced by an alert that intersects the configured operational boundary.

### New York City

Include these five county-equivalent boroughs:

| Borough / county-equivalent | State | County FIPS | Common NWS county UGC |
|---|---|---:|---|
| Bronx | NY | 005 | `NYC005` |
| Kings (Brooklyn) | NY | 047 | `NYC047` |
| New York (Manhattan) | NY | 061 | `NYC061` |
| Queens | NY | 081 | `NYC081` |
| Richmond (Staten Island) | NY | 085 | `NYC085` |

Also include NWS forecast and marine zones only when their authoritative geometry intersects the five-borough boundary. This is important for coastal flood, marine, wind, heat, and other zone-based products that may not list a county UGC.

### Explicit non-goals unless separately approved

The following are **not** included by this document:

- the rest of New York State;
- Long Island outside Queens;
- Westchester, Rockland, Nassau, or Suffolk Counties;
- Connecticut;
- broad national/coastal marine coverage not intersecting the configured boundary.

A future expansion can add an `NY_METRO` scope if those jurisdictions are desired.

## Existing pipeline behavior to preserve

The current regional design is documented in:

- [`docs/updatedpolygons/README.md`](updatedpolygons/README.md)
- [`docs/NWS_ALERT_GEOMETRY.md`](NWS_ALERT_GEOMETRY.md)

Keep these behaviors unchanged:

1. Poll the official NWS active-alert API with a descriptive `User-Agent` and monitored contact address.
2. Preserve NWS CAP IDs, revisions, cancellation messages, status, effective/end/expiration timestamps, `affectedZones`, UGC values, and direct geometry.
3. Prefer direct NWS CAP warning geometry, then resolved authoritative geometry, then cached NWS zone/UGC geometry.
4. Do not draw a polygon when no authoritative NWS geometry exists.
5. Retain CAP cancellations long enough to suppress the prior version.
6. Keep the current expiration and `last_seen_at` filtering; expired/cancelled alerts must not remain on the dashboard or wallboard.
7. Continue polling every five minutes with bounded retry/backoff and observable failures.

## NiFi changes

### 1. Add source state codes

In the existing regional weather-alert processor group—currently generating one FlowFile per state—add two state records:

```text
NJ
NY
```

The request pattern remains:

```text
https://api.weather.gov/alerts/active?area=${weather.state_code}
```

Expected state-code list after the change:

```text
MD
DE
DC
VA
PA
WV
NJ
NY
```

Set and preserve these attributes on every state-specific FlowFile:

```text
weather.state_code      NJ or NY
weather.coverage_scope  NJ_ALL or NYC_ONLY
weather.source_url      full NWS request URL
```

Suggested source records:

| `weather.state_code` | `weather.coverage_scope` | Meaning |
|---|---|---|
| `NJ` | `NJ_ALL` | Keep all valid NJ coverage. |
| `NY` | `NYC_ONLY` | Keep only official coverage intersecting the NYC boundary. |

### 2. Apply the scope filter after normalization, before database upsert

Do not filter on the free-text `areaDesc` string. It is for display only and may use non-standard names or combine multiple areas.

Implement this priority order:

1. If the CAP alert has direct polygon/multipolygon geometry, retain it when it intersects the scope boundary.
2. Otherwise, if `affectedZones` provides official NWS zone URLs, retain it when any resolved zone geometry intersects the scope boundary.
3. Otherwise, if `geocode.UGC` includes an approved UGC in the scope crosswalk, retain it.
4. If none of these authoritative methods establishes overlap, route the record to a visible `scope-unresolved` path. Do not silently treat it as NYC coverage.

For `NJ_ALL`, a standard `area=NJ` response can be retained, but geometry/UGC should still be preserved for map resolution.

For `NYC_ONLY`, the filter is mandatory. It prevents statewide NY over-collection from appearing in the dashboard.

### 3. Add an authoritative NYC coverage reference

Store or provide a reviewed GeoJSON boundary representing the union of the five NYC boroughs. Recommended project asset name:

```text
assets/data/nyc-five-boroughs.geojson
```

Requirements:

- WGS84 / EPSG:4326 coordinates;
- valid `Polygon` or `MultiPolygon` GeoJSON;
- properties identifying borough, county-equivalent name, state, and county FIPS;
- a documented source and retrieval date;
- no simplification that materially changes shoreline/coastal intersections.

Also maintain a machine-readable crosswalk, for example:

```text
config/alert_scope_crosswalk.json
```

Example logical content:

```json
{
  "NYC_ONLY": {
    "state_codes": ["NY"],
    "county_ugc": ["NYC005", "NYC047", "NYC061", "NYC081", "NYC085"],
    "boundary_file": "assets/data/nyc-five-boroughs.geojson"
  },
  "NJ_ALL": {
    "state_codes": ["NJ"]
  }
}
```

Do not hard-code the five NYC UGC values independently in several NiFi processors, scripts, and PHP endpoints. The crosswalk must be the maintained source of truth.

### 4. Extend NWS zone-cache discovery

The zone-cache branch should continue to fetch GeoJSON only for zone URLs/UGCs actually referenced by an in-scope alert.

New valid UGC patterns include:

```text
NJC[0-9]{3}
NJZ[0-9]{3}
NYC[0-9]{3}
NYZ[0-9]{3}
ANZ[0-9]{3}
```

Do not restrict the generic UGC validator to the old six-state prefixes. Keep the existing general validation pattern:

```text
^[A-Z]{2}[CZ][0-9]{3}$
```

That pattern already accepts `NJC`, `NJZ`, `NYC`, and `NYZ`. Marine zones remain a separate `ANZ###` case obtained from official affected-zone URLs.

### 5. Preserve source attribution

For every expanded alert, keep:

- `source_area` (`NJ` or `NY` request source);
- `weather.coverage_scope` during processing;
- NWS alert ID/revision;
- direct geometry and/or source zone URLs;
- retrieval timestamp and `last_seen_at`.

`source_area = NY` does not mean “the alert covers all of New York.” The configured scope and official geometry/zone references decide whether it is shown.

## Database considerations

No new alert table is required if the existing `weather_alerts` and `nws_alert_zones` structures already preserve the required CAP fields.

Recommended optional fields if they do not already exist:

```sql
ALTER TABLE weather_alerts
  ADD COLUMN coverage_scope VARCHAR(32) NULL,
  ADD INDEX idx_weather_alerts_scope_seen (coverage_scope, last_seen_at);
```

Only add this field if the current upsert and history policy can preserve it safely. It is operational provenance, not a replacement for NWS geometry.

If a single official alert is fetched through multiple state requests, deduplicate by the existing CAP ID/revision strategy. Do not create one row per source-state fetch.

## Dashboard and wallboard changes

### Dashboard

The existing alert map endpoint is geographically agnostic: once in-scope NJ/NYC alerts and zone geometry are stored, it can render them without a separate New Jersey map branch.

Update user-facing regional wording where it is a fixed six-state list. Use:

```text
PA, MD, DE, VA, WV, DC, NJ, and NYC
```

For clarity, prefer this wording in detailed pages:

```text
Active official NWS weather alerts for PA, MD, DE, VA, WV, DC, all of NJ, and the five NYC boroughs.
```

### Wallboard

The wallboard already displays every active alert and its `area_desc` jurisdiction list. After the ingestion change, it will show valid NJ and NYC alerts automatically.

Do not change the wallboard to describe the whole of New York State. Its subtitle should be updated only after the scope filter has passed validation, for example:

```text
Current regional conditions for PA, MD, DE, VA, WV, DC, NJ, and NYC
```

## Deployment sequence

1. Export/back up the current NiFi weather-alert process group.
2. Obtain and validate `nyc-five-boroughs.geojson` and the UGC crosswalk.
3. Add the `NJ` and `NY` source-state FlowFiles, with the scope attributes above.
4. Add/test the post-normalization scope filter for `NYC_ONLY`.
5. Expand the zone-cache branch and confirm it fetches only referenced, in-scope NJ/NYC zones.
6. Keep new processors stopped until all controller services and relationships validate.
7. Start the new state requests and inspect provenance, scope-rejected, and failure queues.
8. After one or more five-minute cycles, run the SQL checks below.
9. Verify dashboard text cards, alert map geometry, full alert modal, event captures, reports, and the wallboard.
10. Update visible regional wording only after validation passes.

## Validation SQL

Run these in the dashboard database after at least one successful five-minute poll.

### 1. Confirm recent NJ and NY ingestion

```sql
SELECT
  source_area,
  COUNT(*) AS recent_records,
  MAX(last_seen_at) AS latest_seen
FROM weather_alerts
WHERE source_area IN ('NJ', 'NY')
  AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE
GROUP BY source_area
ORDER BY source_area;
```

Expected: both `NJ` and `NY` have recent records whenever NWS has active alert responses; an empty result may be legitimate if there are no active alerts and the flow has no successful empty-run tracking. Check the NiFi source-run/failure status in that case.

### 2. Review active NJ alerts

```sql
SET @now_et = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'America/New_York');

SELECT alert_id, event, severity, area_desc, ends, expires, last_seen_at
FROM weather_alerts
WHERE source_area = 'NJ'
  AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE
  AND COALESCE(ends, expires) > @now_et
ORDER BY COALESCE(ends, expires), event;
```

Expected: alerts genuinely applicable to New Jersey, with future end/expiration times.

### 3. Review active NYC-only alerts

If `coverage_scope` was added:

```sql
SET @now_et = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'America/New_York');

SELECT alert_id, event, severity, area_desc, ends, expires, last_seen_at
FROM weather_alerts
WHERE source_area = 'NY'
  AND coverage_scope = 'NYC_ONLY'
  AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE
  AND COALESCE(ends, expires) > @now_et
ORDER BY COALESCE(ends, expires), event;
```

Expected: five-borough or intersecting marine/forecast-zone coverage only. A record exclusively describing an upstate New York area is a scope-filter defect.

### 4. Find potentially out-of-scope NY records

This query is a review aid, not a substitute for geometry intersection:

```sql
SELECT alert_id, event, area_desc, affected_zones_json, geocode_json, last_seen_at
FROM weather_alerts
WHERE source_area = 'NY'
  AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE
ORDER BY last_seen_at DESC, event;
```

Review any row that does not include an NYC UGC/zone or an intersection with `nyc-five-boroughs.geojson`. Do not use a negative text search to make the final retention decision.

### 5. Confirm cache geometry is available for the new zone families

```sql
SELECT
  LEFT(zone_id, 3) AS zone_prefix,
  COUNT(*) AS cached_zones,
  SUM(geometry_geojson IS NOT NULL AND JSON_VALID(geometry_geojson)) AS valid_geometries,
  MAX(updated_at) AS latest_update
FROM nws_alert_zones
WHERE zone_id REGEXP '^(NJC|NJZ|NYC|NYZ|ANZ)[0-9]{3}$'
GROUP BY LEFT(zone_id, 3)
ORDER BY zone_prefix;
```

If the zone table does not have `updated_at`, substitute its actual load/update timestamp column.

## Acceptance criteria

The expansion is complete only when all conditions are met:

- [ ] The weather flow polls `NJ` and `NY` every five minutes and records success/failure separately.
- [ ] All valid New Jersey alerts can reach the dashboard.
- [ ] Only NYC five-borough/intersecting official coverage from the NY source reaches the dashboard.
- [ ] NY alerts outside the approved NYC scope do not appear merely because `area=NY` was queried.
- [ ] NWS direct geometry is preferred whenever available.
- [ ] Referenced NJ/NYC county, forecast, and relevant marine zone geometry resolves through `nws_alert_zones` when direct geometry is unavailable.
- [ ] Active/cancelled/expired CAP revisions behave correctly in text cards, maps, reports, event snapshots, and the wallboard.
- [ ] The full-alert modal shows the official text and jurisdiction list for NJ/NYC alerts.
- [ ] Dashboard/wallboard wording accurately says `NJ and NYC`, not all of New York State.
- [ ] A state-request or zone-cache failure does not erase last-known-good records from other jurisdictions.

## Required files before implementation

Provide or create these assets before changing the NY scope filter:

1. `assets/data/nyc-five-boroughs.geojson` — reviewed five-borough boundary, EPSG:4326.
2. `config/alert_scope_crosswalk.json` — NYC UGC identifiers and scope definition.
3. A short source note recording the origin, license/terms, retrieval date, and validation method for the boundary file.
4. Export of the existing NiFi regional weather-alert process group before modification.

## References

- [NWS active alerts API](https://api.weather.gov/alerts/active)
- [NWS API documentation](https://www.weather.gov/documentation/services-web-api)
- [Current regional polygon deployment guide](updatedpolygons/README.md)
- [Alert geometry resolution design](NWS_ALERT_GEOMETRY.md)
