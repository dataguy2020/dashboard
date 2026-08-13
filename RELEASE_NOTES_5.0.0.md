# Chesapeake Operations Dashboard 5.0.0 Release Notes

Release 5.0.0 changes the dashboard's primary power-operations model from county-level outage reporting to ZIP-code-level current conditions and history. It also begins a backend modernization that separates HTTP handling from database access while preserving the existing public endpoint paths.

These notes describe the changes from tag `4.6.0.1.Phase.3` through the current `5.0.0` implementation.

## Highlights

- Made ZIP-code power outages the default operational view.
- Added a statewide ZIP outage choropleth backed by ZIP boundary geometry.
- Added current and historical ZIP outage APIs, ZIP-specific history, and historical map playback.
- Updated ZIP operational summaries and history to use ZIP data.
- Retained county snapshots as the authoritative live statewide total where ZIP allocations overlap.
- Added a shared PHP HTTP layer and a dedicated power-outage repository.
- Retained county boundaries and county data as an optional secondary view where available.

## Power data model

- Replaced `md_power_outages_county` as the primary live power source with `md_power_outages_zip_current`.
- Replaced county history as the primary playback/history source with `md_power_outages_zip_history`.
- Joined current ZIP outage records to `md_zip_code_shapes` for map geometry.
- Restricted operational ZIP records to valid five-digit ZIP codes.
- Standardized the ZIP data exposed to the browser, including:
  - ZIP code and source UID.
  - Customers out, customers served, and percent out.
  - Observation, first-seen, last-seen, and ingestion timestamps.
- Added timestamp fallbacks so `observed_at`, `last_seen_at`, and `ingest_time` can provide the best available snapshot time.
- Limited live ZIP queries to records from the most recent five-minute snapshot window.
- Calculated ZIP-level customer and outage totals and coverage counts from current ZIP records.
- Added active-ZIP, total-ZIP, and mapped-ZIP counts.
- Preserved county querying in the repository for the optional county view and live statewide-total fallback.

## Map and operations interface

- Made the ZIP-code outage layer visible by default.
- Kept county boundaries available as an optional layer.
- Added a ZIP/county view selector to the Operations panel.
- Changed the default status table, filter prompt, selection instructions, and column heading to ZIP-code terminology.
- Added ZIP search and filtering.
- Added sortable ZIP results for ZIP code, customers out, and percent out.
- Added direct selection from both ZIP polygons and table rows.
- Added ZIP-specific selection summaries with customers out, customers served, outage percentage, and observation time.
- Added map styling by either customers out or percent out.
- Added dynamic choropleth legends and selected-ZIP highlighting.
- Added ZIP boundary coverage reporting so records without usable geometry remain visible in operational totals and tables.
- Simplified large Polygon and MultiPolygon rings before returning them to the browser, reducing GeoJSON payload and rendering cost while keeping rings closed.
- Added optional municipal-boundary overlays for Pennsylvania, Virginia, West Virginia, and Delaware.
- Updated the map mode and snapshot displays for live and historical ZIP conditions.

## Historical outages and playback

- Added statewide history generated from the ZIP history table.
- Added history for an individual ZIP code.
- Added supported history ranges of 24 hours, 7 days, 30 days, 90 days, 180 days, 1 year, 3 years, and all available data.
- Added historical ZIP snapshots selected by Unix timestamp.
- For each ZIP, snapshot lookup uses its newest observation at or before the requested time.
- Updated the map timeline to load ZIP history points and replay ZIP-level snapshots.
- Added 24-hour, 7-day, 30-day, and 90-day map-playback ranges.
- Added play/pause, live return, timeline scrubbing, and 1x/2x/4x playback controls.
- Preserved live outage data before entering playback and restores it when returning to live mode.
- Updated the statewide outage-history modal and chart to describe and graph ZIP-derived statewide data.

## Operational summaries

- Updated ZIP-based Customers Out and Statewide Outage displays, charts, and incident summaries.
- Used the latest county snapshot as the authoritative live statewide total where ZIP allocations overlap.
- Updated the overview endpoint to de-duplicate current ZIP records within the latest snapshot window.
- Kept county data available for the optional county view and statewide-total fallback.

## API changes

- Updated `api/outages.php` to return current ZIP metrics.
- Updated `api/outages_zip.php` to return current ZIP rows, aggregate totals, coverage counts, and a GeoJSON `FeatureCollection`.
- Updated `api/outage_history.php` to support statewide or ZIP scope and the expanded range allowlist.
- Updated `api/outage_snapshot.php` to return the latest per-ZIP historical state at or before a requested timestamp.
- Updated `api/overview.php` to calculate the power summary from the current ZIP table.
- Kept the existing endpoint filenames stable for browser and deployment compatibility.
- Added a temporary compatibility path in `api/outages_zip.php` for partially synchronized legacy deployments that do not yet contain the new application bootstrap.

## Backend architecture

- Added `src/bootstrap.php` with a lightweight `MarylandEoc\\` autoloader, allowing deployment without a generated Composer `vendor` directory.
- Added matching PSR-4 autoload metadata to `composer.json`.
- Added `MarylandEoc\\Repository\\PowerOutageRepository` to centralize current ZIP data, ZIP GeoJSON, optional county data, outage history, historical snapshots, normalization, date handling, aggregation, and geometry simplification.
- Migrated the power endpoints to thin controllers that construct the repository and delegate query work.
- Added `MarylandEoc\\Http\\Endpoint` for consistent endpoint execution.
- Added `MarylandEoc\\Http\\JsonResponse` for JSON output and response headers.
- Added `MarylandEoc\\Http\\QueryParameters` for allowlisted history ranges, scope validation, five-digit ZIP validation, and non-negative timestamp parsing.
- Added a standard response envelope for migrated endpoints:

  ```json
  {
    "ok": true,
    "data": {},
    "generated_at": "ISO-8601 timestamp"
  }
  ```

- Added an `X-Request-ID` response header to migrated endpoints.
- Changed migrated endpoint failures to return a generic error and request ID while logging detailed exception information server-side.
- Added strict type declarations to the migrated endpoint and application classes.

## Front-end compatibility

- Updated the dashboard API helper to consume the new response envelope while continuing to work with legacy endpoint payloads.
- Updated outage rendering, selection, summaries, charts, filters, and playback to use ZIP fields such as `zip_code` and `observed_at`.
- Retained county-specific rendering paths for the optional county display.
- Updated visible product labels, browser title, README, changelog, and `VERSION` metadata to 5.0.0.
- Updated CSS and JavaScript cache-busting references for the 5.0.0 asset set.
- Added a Data Sources dialog with feed/map-service attribution and a non-endorsement notice.

## Documentation

- Updated the README to describe ZIP outage choropleths and current/historical ZIP playback.
- Added architecture documentation covering browser, controller, HTTP, repository, bootstrap, database, error-contract, and extension responsibilities.
- Documented the preferred controller-to-repository request flow and the migration path for remaining legacy endpoints.
- Documented that database credentials and dumps remain outside the distributable repository and that the web account should use read-only access to required tables or views.


## Weather-alert corrections

- Excluded cancelled, cleared, expired, test, exercise, draft, and system CAP messages from active operational alerts.
- Retained recent cancellation messages long enough to suppress the older revision they cancel.

## Deployment and compatibility notes

- PHP 8.4 or newer remains required, with PDO and JSON extensions.
- The application now expects these power-operation tables:
  - `md_power_outages_zip_current`
  - `md_power_outages_zip_history`
  - `md_zip_code_shapes`
- Existing county data can still support the optional county view, but it is not required for primary ZIP-based power operations.
- Public map tile services still require internet access and their attribution must remain visible.
- Existing public API filenames remain unchanged, but consumers of migrated endpoints should accept the new `{ok, data, generated_at}` envelope.
- The `api/outages_zip.php` legacy fallback is transitional and can be removed after production deployments are guaranteed to synchronize complete release artifacts atomically.

## Unchanged capabilities carried forward from 4.5.0

The release retains the existing weather alerts, aviation/METAR and FAA advisory views, air-quality overlay, river gauges, road closures, news, gas-price history, mobile navigation, light/dark themes, selectable basemaps, fullscreen map control, street-level zoom, deployment automation, health checks, backups, and rollback support.
