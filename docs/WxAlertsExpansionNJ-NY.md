# NWS Weather-Alert Expansion: New Jersey and New York

## Goal

Extend the existing official NWS weather-alert pipeline from:

```text
PA, MD, DE, VA, WV, DC
```

to include full statewide coverage for:

```text
NJ — all of New Jersey
NY — all of New York
```

The final operational coverage becomes:

```text
PA, MD, DE, VA, WV, DC, NJ, NY
```

This is an official-NWS-alert expansion only. It preserves CAP alert metadata and authoritative NWS geometry; it does not create inferred alert coverage from free-text area descriptions.

## Scope

### New Jersey

Include all valid active alerts returned by:

```text
https://api.weather.gov/alerts/active?area=NJ
```

This includes county, forecast/public, and relevant referenced marine zones.

### New York

Include all valid active alerts returned by:

```text
https://api.weather.gov/alerts/active?area=NY
```

This includes all of New York State: New York City, Long Island, Lower Hudson Valley, Capital Region, Central New York, Western New York, and other NY jurisdictions returned by NWS.

There is no NYC-only filter and no borough-boundary asset required for this statewide NY scope.

## Required marine coverage

The expansion must include all **official active marine alerts** that apply to New Jersey or New York waters, not only land county/forecast-zone alerts.

Treat a marine alert as in scope when either condition is true:

1. It is returned by the official `area=NJ` or `area=NY` active-alert request and contains a marine `affectedZones` reference; or
2. Its direct NWS geometry or resolved official marine-zone geometry intersects the configured NJ/NY marine display domain.

At minimum, support these NWS marine-zone families when they are referenced by an active alert:

```text
ANZ###  Atlantic/coastal, harbor, sound, and nearshore marine zones
LEZ###  Lake Erie marine zones
LOZ###  Lake Ontario marine zones
```

`ANZ` is needed for New Jersey coastal waters, New York Harbor, Long Island Sound, and Atlantic coastal waters. `LEZ` and `LOZ` are needed because the statewide New York scope includes the Great Lakes shoreline.

Do not require a county UGC for a marine alert. Marine products often provide their authoritative coverage through `affectedZones`/marine-zone URLs rather than county references.

Do not ingest every national marine alert. The alert must be associated with the NJ/NY state response or have authoritative geometry overlap with the configured NJ/NY coverage domain.

### Marine-zone cache requirements

The NWS zone-cache branch must:

- read each referenced `affectedZones` URL;
- preserve the terminal marine zone ID and source URL;
- retrieve the official NWS GeoJSON for that zone;
- store valid `Polygon`, `MultiPolygon`, or `GeometryCollection` data in `nws_alert_zones`;
- refresh only zones referenced by current/recent in-scope alerts or needed by the existing cache-refresh policy;
- retain source type as `marine` where the NWS zone URL identifies it as such.

The current URL-based resolver is essential here. The county/forecast UGC regular expression is not intended to validate marine IDs; marine IDs must flow through the official zone-URL path.

## Existing pipeline behavior to preserve

The current regional design is documented in:

- [`docs/updatedpolygons/README.md`](updatedpolygons/README.md)
- [`docs/NWS_ALERT_GEOMETRY.md`](NWS_ALERT_GEOMETRY.md)

Keep these behaviors unchanged:

1. Poll the official NWS active-alert API with a descriptive `User-Agent` and monitored contact address.
2. Preserve NWS CAP IDs, revisions, cancellation messages, status, effective/end/expiration timestamps, `affectedZones`, UGC values, and direct geometry.
3. Prefer direct NWS CAP warning geometry, then resolved authoritative geometry, then cached NWS zone/UGC geometry.
4. Do not draw a polygon when no authoritative NWS geometry exists.
5. Retain CAP cancellations long enough to suppress older CAP revisions.
6. Continue filtering expired alerts by their Eastern-Time end/expiration time and suppress stale records using `last_seen_at`.
7. Poll every five minutes with bounded retry/backoff and observable failure routes.

## NiFi changes

### 1. Add the two source-state records

In the existing regional weather-alert process group, add `NJ` and `NY` to the state-code generator/list. The final list must be:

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

For each generated FlowFile, set/preserve:

```text
weather.state_code  MD, DE, DC, VA, PA, WV, NJ, or NY
weather.source_url  https://api.weather.gov/alerts/active?area=${weather.state_code}
```

The request pattern remains:

```text
https://api.weather.gov/alerts/active?area=${weather.state_code}
```

`weather.state_code`/`source_area` is provenance: it records which state request returned the alert. It is not a claim that the alert covers the entire state.

### 2. Normalize and upsert every valid NJ/NY result

After the normalizer validates a response, allow valid records from the two new source areas through the existing `weather_alerts` upsert path.

Update any validation/allow-list expression that currently accepts only:

```text
MD|DE|DC|VA|PA|WV
```

to accept:

```text
MD|DE|DC|VA|PA|WV|NJ|NY
```

Do not filter on `areaDesc`. The NWS `area` request parameter selects the state response; `areaDesc` is display context only.

If the same CAP alert is returned from more than one state query, keep the existing CAP ID/revision deduplication behavior. Do not write duplicate records solely because a multi-state alert was retrieved through both requests.

### 3. Preserve geometry and zone references

For every NJ/NY record, retain at least:

| NWS field | Dashboard/database field | Purpose |
|---|---|---|
| `id` | `alert_id` | Stable CAP ID and revision tracking |
| `geometry` | `geometry_geojson` | Direct official warning polygon |
| `affectedZones` | `affected_zones_json` | Authoritative zone-geometry fallback |
| `geocode.UGC` | `geocode_json` | County/forecast-zone fallback |
| `event`, `severity`, `certainty`, `urgency` | existing fields | Alert styling and operator context |
| `effective`, `onset`, `expires`, `ends`, `sent` | existing fields | Active/expired status and reporting |
| `areaDesc`, `headline`, `description`, `instruction` | existing fields | Full official alert text and jurisdictions |

Store valid UTF-8 JSON. Do not replace a direct warning polygon with a generic zone polygon.

### 4. Extend NWS zone-cache discovery

The zone-cache branch must retrieve authoritative GeoJSON only for zone URLs/UGCs referenced by an alert. It must not preload all national zones.

New UGC families expected from NJ and NY include:

```text
NJC###  New Jersey county zone
NJZ###  New Jersey forecast/public zone
NYC###  New York county zone
NYZ###  New York forecast/public zone
ANZ###  Atlantic/coastal/harbor/sound marine zone (URL-driven)
LEZ###  Lake Erie marine zone (URL-driven)
LOZ###  Lake Ontario marine zone (URL-driven)
```

The current generic UGC validation pattern already supports the new county/forecast identifiers:

```text
^[A-Z]{2}[CZ][0-9]{3}$
```

Keep it generic; do not hard-code only the former six-state prefixes. Continue resolving `ANZ`, `LEZ`, and `LOZ` marine zones from their official `affectedZones` URLs and cache every referenced NJ/NY marine zone that is active or covered by the cache-refresh policy.

### 5. Failure handling

Keep the two new state requests independent:

```text
Generate state codes
  → Set weather.state_code
  → InvokeHTTP: NWS active alerts by state
  → Normalize official CAP alert records
  → Upsert weather_alerts
  → Extract affectedZones + UGC references
  → De-duplicate zone IDs/URLs
  → InvokeHTTP: NWS zone GeoJSON
  → Upsert nws_alert_zones
```

A failure for `NY` must not block or erase valid alerts from NJ or the existing states. Route HTTP 429/5xx, invalid JSON, and unrecoverable errors to an observable failure path; never overwrite last-known-good alert/zone data with an error response.

## County boundary coverage for maps and reports

### Current status

The existing `assets/data/mid-atlantic-counties.geojson` contains these county boundary sets:

```text
DE  3
MD  24
PA  67
VA  133
WV  55
```

Washington, DC is supplied separately in `assets/data/washington-dc-boundary.geojson`.

It does **not** currently contain New Jersey or New York county boundaries. Therefore alert geometry can be ingested and displayed once the NiFi work is complete, but NJ/NY county outlines will be absent from regional base maps and event-report maps until the boundary data is added.

### Required county additions

Add authoritative county-equivalent polygons for:

```text
NJ  21 counties
NY  62 county-equivalents, including the five NYC boroughs
```

Use an authoritative boundary source (recommended: U.S. Census Bureau TIGER/Line county-equivalent data), normalize to WGS84 / EPSG:4326 GeoJSON, and retain at least:

```text
STATE      numeric state FIPS string, e.g. 34 or 36
STATEFP    numeric state FIPS string
COUNTYFP   county FIPS string
BASENAME   county-equivalent display name
NAME       source name
```

Merge the new NJ and NY features into:

```text
assets/data/mid-atlantic-counties.geojson
```

Expected feature count after a correct merge:

```text
282 existing county features + 21 NJ + 62 NY = 365 features
```

Keep `washington-dc-boundary.geojson` separate unless the existing report/map code is deliberately refactored to use a single DC-inclusive boundary source.

### County-boundary acceptance checks

- [ ] The merged county GeoJSON has 365 features.
- [ ] State FIPS `34` has 21 features (NJ).
- [ ] State FIPS `36` has 62 features (NY).
- [ ] NYC county-equivalents are present: Bronx, Kings, New York, Queens, and Richmond.
- [ ] Existing DE/MD/PA/VA/WV features remain unchanged.
- [ ] Map/report bounds are expanded so NY is not clipped; existing Maryland-focused report maps must not keep fixed geographic bounds.
- [ ] Alert polygons remain authoritative NWS geometry; county lines are only a visual reference layer.

## Dashboard and wallboard changes

### Dashboard

`api/alert_map.php` is already geographically agnostic. Once NJ and NY alerts/authoritative zones are stored, it can render their geometry without a dedicated map branch.

Update any hard-coded six-state wording to:

```text
PA, MD, DE, VA, WV, DC, NJ, and NY
```

Recommended expanded wording:

```text
Active official NWS weather alerts for PA, MD, DE, VA, WV, DC, NJ, and NY.
```

### Wallboard

The wallboard already lists every active alert with its full NWS `area_desc` jurisdiction list. Valid NJ and NY alerts will appear after the NiFi ingestion expansion.

Update the wallboard subtitle after validation passes:

```text
Current regional conditions for PA, MD, DE, VA, WV, DC, NJ, and NY
```

Because this is now statewide NY coverage, do not describe it as NYC-only.

## Deployment sequence

1. Export/back up the currently running regional weather-alert NiFi process group.
2. Add `NJ` and `NY` to the source state-code generator/list.
3. Update any state-code validation/route expressions to accept both values.
4. Confirm the normalizer preserves direct geometry, `affectedZones`, and UGC values for NJ/NY records.
5. Confirm the zone-cache discovery accepts `NJC`, `NJZ`, `NYC`, and `NYZ` UGCs plus referenced marine zone URLs.
6. Keep the new/changed processors stopped until their controller services and relationships validate.
7. Start the two state requests and inspect success, empty-response, retry, and failure queues.
8. Wait for at least one successful five-minute poll cycle.
9. Run the validation SQL below.
10. Verify Weather & Alerts, Maps, event snapshots, reports, and the wallboard before changing visible regional wording.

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

Expected: both `NJ` and `NY` receive recent records when NWS returns active alerts. An empty result can be legitimate when no alerts are active; confirm successful-empty responses in NiFi rather than assuming the flow failed.

### 2. List current NJ/NY alerts

```sql
SET @now_et = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'America/New_York');

SELECT
  source_area,
  alert_id,
  event,
  severity,
  area_desc,
  ends,
  expires,
  last_seen_at
FROM weather_alerts
WHERE source_area IN ('NJ', 'NY')
  AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE
  AND COALESCE(ends, expires) > @now_et
ORDER BY source_area, COALESCE(ends, expires), event;
```

Expected: all current official NJ and NY alerts, with future end/expiration times. Review the NWS source product when a timestamp is uncertain; do not use browser-local time as the authoritative test.

### 3. Verify direct and fallback geometry coverage

```sql
SET @now_et = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'America/New_York');

SELECT
  source_area,
  COUNT(*) AS active_alerts,
  SUM(geometry_geojson IS NOT NULL AND JSON_VALID(geometry_geojson)) AS direct_geometry,
  SUM(resolved_geometry_geojson IS NOT NULL AND JSON_VALID(resolved_geometry_geojson)) AS resolved_geometry,
  SUM(affected_zones_json IS NOT NULL AND JSON_LENGTH(affected_zones_json) > 0) AS zone_references,
  SUM(geocode_json IS NOT NULL AND JSON_LENGTH(geocode_json) > 0) AS ugc_references
FROM weather_alerts
WHERE source_area IN ('NJ', 'NY')
  AND last_seen_at >= UTC_TIMESTAMP() - INTERVAL 20 MINUTE
  AND COALESCE(ends, expires) > @now_et
GROUP BY source_area;
```

### 4. Confirm new zone families are cached

```sql
SELECT
  LEFT(zone_id, 3) AS zone_prefix,
  COUNT(*) AS cached_zones,
  SUM(geometry_geojson IS NOT NULL AND JSON_VALID(geometry_geojson)) AS valid_geometries
FROM nws_alert_zones
WHERE zone_id REGEXP '^(NJC|NJZ|NYC|NYZ|ANZ|LEZ|LOZ)[0-9]{3}$'
GROUP BY LEFT(zone_id, 3)
ORDER BY zone_prefix;
```

If an alert contains an NJ/NY zone reference but it is absent from this result, inspect the zone-cache flow’s miss/failure path.

## Acceptance criteria

The expansion is complete only when all are true:

- [ ] The weather flow polls `NJ` and `NY` every five minutes.
- [ ] All valid active New Jersey alerts can reach the dashboard.
- [ ] All valid active New York alerts can reach the dashboard.
- [ ] NJ/NY direct NWS geometry displays when supplied.
- [ ] Referenced NJ/NY county, forecast, and marine zone geometry—including `ANZ`, `LEZ`, and `LOZ` when applicable—resolves through `nws_alert_zones` when direct geometry is unavailable.
- [ ] Active NJ/NY marine alerts appear in the text list and map only with official direct or zone geometry; no synthetic marine boundary is drawn.
- [ ] Alerts outside the old six-state coverage are not dropped by a stale state-code allow-list.
- [ ] Multi-state alerts are not duplicated because they were fetched through multiple state requests.
- [ ] Current, expired, cancelled, and superseded CAP revisions behave correctly in text cards, maps, reports, event snapshots, and the wallboard.
- [ ] The full-alert modal presents the official text and jurisdiction list for NJ/NY alerts.
- [ ] User-facing regional wording accurately includes `NJ` and `NY`.
- [ ] A one-state NWS API or zone-cache failure does not disrupt data from other states.

## What is needed before implementation

1. Export of the currently running regional NWS weather-alert NiFi process group as JSON (the flow that currently polls MD/DE/DC/VA/PA/WV and writes `weather_alerts`).
2. Confirmation that the desired scope is exactly **all NJ and all NY**, including all official active associated Atlantic/coastal, harbor/sound, Lake Erie, and Lake Ontario marine alerts.

No NYC borough boundary, NYC-only crosswalk, NWS API key, or database credential is needed for this statewide expansion.

## References

- [NWS active alerts API](https://api.weather.gov/alerts/active)
- [NWS API documentation](https://www.weather.gov/documentation/services-web-api)
- [Current regional polygon deployment guide](updatedpolygons/README.md)
- [Alert geometry resolution design](NWS_ALERT_GEOMETRY.md)
