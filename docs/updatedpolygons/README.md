# Regional NWS Weather-Alert Polygon Update

## Goal

Extend the existing NWS weather-alert pipeline and map coverage from Maryland-only alert ingestion to the eight-state operational region:

```text
MD, DE, DC, VA, PA, WV, NJ, NY
```

Use `WV`, not `WVA`.

This update is for **official NWS weather-alert polygons**. It does not add evacuation zones, evacuation routes, or inferred geography.

## What the dashboard already does

The dashboard endpoint [`api/alert_map.php`](../../api/alert_map.php) already supports all stored alert records. It draws a feature only when one of these authoritative geometries is available, in this order:

1. Direct NWS CAP alert geometry (`weather_alerts.geometry_geojson`)
2. Previously resolved authoritative NWS geometry (`resolved_geometry_geojson`)
3. Cached NWS zone geometry matched from `affected_zones_json`
4. Cached NWS zone geometry matched from `geocode_json` UGC codes

No dashboard geographic filter limits this endpoint to Maryland. Therefore the primary work is in the **weather NiFi flow** and NWS zone-cache coverage.

## Required NiFi behavior

### 1. Retrieve active alerts for every covered jurisdiction

Use the NWS active-alert API and retrieve the current operational alert set for each state/territory code:

```text
MD
DE
DC
VA
PA
WV
```

Recommended pattern: create one FlowFile per code, set a `weather.state_code` attribute, invoke the NWS active-alert endpoint for that code, then merge/store the normalized results.

Use the official NWS endpoint pattern:

```text
https://api.weather.gov/alerts/active?area=${weather.state_code}
```

Provide a descriptive `User-Agent` header with a monitored contact address, as required by NWS API policy. Preserve the original NWS alert identifier and observation timestamps.

Do not use a single text search of `areaDesc`; the NWS `area` request parameter is the source selection.

### 2. Preserve geometry and zone references during normalization

For every alert, retain at least these values in the row written to `weather_alerts`:

| NWS field | Database column | Why it is required |
|---|---|---|
| `id` | `alert_id` | Stable CAP alert identifier / revision tracking |
| `geometry` | `geometry_geojson` | Direct official warning polygon when supplied |
| `affectedZones` | `affected_zones_json` | Exact NWS zone URLs for fallback geometry |
| `geocode.UGC` | `geocode_json` | County/marine/forecast-zone fallback matching |
| `event`, `severity`, `certainty`, `urgency` | existing alert columns | Map styling and popup details |
| `effective`, `onset`, `expires`, `ends`, `sent` | existing time columns | Current-alert filtering and report timing |
| `areaDesc`, `headline`, `description`, `instruction` | existing alert columns | Operator context; never used to invent geometry |

Store JSON as valid UTF-8 JSON. Keep missing values as `NULL` or an empty JSON array/object consistent with the current flow—never put literal text such as `N/A` into JSON fields.

### 3. Cache NWS zone geometry for all eight states

Direct NWS warning polygons are not supplied for every alert. Build or extend the NWS zone-cache flow so it retrieves and stores authoritative geometry for referenced zone URLs / UGCs in these state prefixes:

```text
MDC, MDZ, ANZ
DEC, DEZ, ANZ
DCC, DCZ
VAC, VAZ, ANZ
PAC, PAZ
WVC, WVZ
NJC, NJZ, ANZ
NYC, NYZ, ANZ, LEZ, LOZ
```

`ANZ` marine zones cover Atlantic/coastal, harbor, and sound areas; `LEZ` and `LOZ` cover the New York Great Lakes waters. Cache these only when they are actually referenced by an alert. Do not load every national marine zone merely because it has a matching prefix.

For each referenced NWS zone URL, request its GeoJSON representation from the URL supplied by NWS, or use the corresponding NWS zone endpoint. Store one canonical row in `nws_alert_zones` with:

```text
zone_id
zone_type
zone_name
source_url
geometry_geojson
```

Use the canonical terminal zone ID from the NWS URL (for example, `VAC001`, `PAZ020`, or `ANZ533`). Existing dashboard resolution matches both exact zone URL and canonical zone ID.

### 4. Upsert safely and retain CAP revisions

- Upsert by the existing alert identity/revision strategy; do not duplicate the same CAP revision on every poll.
- Retain new revisions so the dashboard can choose the newest active segment and reports can show alerts issued during an event.
- Preserve cancellations long enough for the existing alert-selection logic to suppress older active revisions.
- Do not replace a direct NWS warning polygon with a generic county/zone polygon.

### 5. Schedule and resilience

- Poll active alerts every **5 minutes**.
- Cache/refresh a zone only when it is referenced, missing, malformed, or older than the chosen reference-data refresh threshold.
- Use bounded retry/backoff for NWS HTTP 429/5xx responses.
- Route unrecoverable HTTP or JSON errors to an observable failure path; do not overwrite last-known-good alert or zone geometry with an error response.

## Required connection layout

```text
Generate state codes
  → Set weather.state_code
  → InvokeHTTP: NWS active alerts for state
  → Normalize alert records
  → Write/Upsert weather_alerts
  → Extract affectedZones + UGC references
  → De-duplicate referenced zone IDs/URLs
  → InvokeHTTP: NWS zone GeoJSON
  → Normalize zone geometry
  → Write/Upsert nws_alert_zones
```

The `weather_alerts` branch and `nws_alert_zones` branch may run independently after alert normalization. The alert write must not wait for zone-cache completion; the dashboard will draw direct geometry immediately and pick up zone fallback geometry on the next map refresh.

## Dashboard changes

No regional filter is required in [`api/alert_map.php`](../../api/alert_map.php). Once the expanded alerts and zones are present, it will draw them.

Recommended UI text changes:

- Change Maryland-only page/subtitle wording to `Active official NWS weather alerts for MD, DE, DC, VA, PA, WV, NJ, and NY` where appropriate.
- Keep the legend based on NWS alert product type.
- In alert popups, display the source geometry type: direct NWS warning polygon, resolved NWS geometry, NWS zone, or NWS UGC zone.

Do not label a zone fallback boundary as a precise warning polygon.

## Deployment order

1. Back up/export the current NiFi weather process group.
2. Import/update the weather flow with the eight state codes and zone-cache branch.
3. Keep processors stopped until their controller services validate.
4. Start the zone cache and alert ingest flow.
5. Confirm valid rows arrive for each state before changing dashboard wording.
6. Validate with the SQL in [`VALIDATION.sql`](VALIDATION.sql).
7. Open Weather & Alerts and Maps in the dashboard, hard-refresh, and verify the legend, popups, and geometry.

## Acceptance criteria

The work is complete only when all are true:

- Active alerts are fetched for MD, DE, DC, VA, PA, WV, NJ, and NY.
- Direct NWS geometry displays whenever NWS provides it.
- Referenced NWS county/forecast/marine zone geometry displays when direct geometry is absent.
- Text-only alerts remain textual; no synthetic polygon is drawn.
- Current/expired/cancelled CAP revisions behave correctly.
- A one-state NWS API failure does not erase or prevent the other seven states' alert updates.
- The dashboard shows no false Maryland-only wording for the regional alert layer.
