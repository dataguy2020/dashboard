# Chesapeake Operations Dashboard Modernization Roadmap

| Document attribute | Value |
| --- | --- |
| Product | Chesapeake Operations Dashboard |
| Baseline | Version 5.0.0 |
| Status | Proposed modernization backlog |
| Primary audience | Product owners, EOC operators, engineering, GIS, security, and operations teams |
| Review cadence | Review after each release and before each implementation phase |

## Purpose

This document defines the prioritized modernization roadmap for the Chesapeake Operations Dashboard. It is based on the current PHP, MariaDB, Leaflet, Chart.js, JavaScript, CSS, API, and deployment architecture.

The primary objective is operational reliability: the dashboard must communicate data age and uncertainty, tolerate partial feed failure, preserve operator context, and remain safe to deploy and use during an incident.

## Guiding principles

1. **Reliability before expansion.** Stabilize refresh, freshness, testing, security, and deployment controls before adding high-complexity feeds.
2. **Authoritative data with visible provenance.** Every operational value must identify its source, observation time, ingestion time, and quality state.
3. **No ambiguous absence.** Zero events, no data, stale data, and failed requests are distinct states.
4. **Preserve operator context.** Refreshes must retain the active view, map extent, layers, filters, selections, expanded records, animation state, and scroll position.
5. **Auditability by design.** Event activity, status transitions, manual updates, and exports must be attributable and reproducible.
6. **Accessibility and field readiness.** Primary workflows must support keyboard, touch, assistive technology, high contrast, reduced motion, and degraded connectivity.
7. **Secure defaults.** Secrets, write operations, attachments, external services, and shared URLs require explicit controls and least privilege.

## Document structure

- **P0 — Reliability foundations:** controls required before broad feature expansion.
- **P1 — Architecture, performance, and safety:** changes that reduce implementation and operational risk.
- **P2 — Operational capability:** operator-facing feeds, workflows, maps, history, and incident management.
- **P3 — Maintainability and documentation:** standards that reduce long-term ownership cost.
- **Detailed capability requirements:** implementation detail for cross-cutting and newly requested capabilities.
- **Delivery roadmap and measures:** sequencing, governance gates, and success indicators.

## Priority summary

| Priority | Improvement | Value | Effort |
| --- | --- | --- | --- |
| P0 | Automated API and browser tests | Prevent silent operational regressions | Medium |
| P0 | Feed freshness and degraded-state reporting | Prevent stale data appearing current | Medium |
| P0 | Atomic, health-checked deployments | Reduce outage and rollback risk | Medium |
| P1 | Complete HTTP/repository migration | Improve consistency and safety | Medium–High |
| P1 | Modularize the front end | Make changes safer and testable | High |
| P1 | Request, caching, and rendering optimization | Improve responsiveness and efficiency | Medium |
| P1 | Accessibility audit | Support inclusive, high-pressure operation | Medium |
| P1 | Security hardening | Reduce browser, API, and supply-chain risk | Medium |
| P2 | Operator workflow features | Improve decision speed and handoffs | Medium–High |
| P2 | NWS warnings, radar, and SPC outlooks | Improve severe-weather situational awareness | High |
| P2 | Winter transportation and continuity feeds | Improve winter-event coordination | High |
| P2 | Incident and event lifecycle tracking | Preserve an auditable operational record | High |
| P2 | State, county, and ZIP-code outage trends | Support impact and restoration analysis | Medium–High |
| P2 | Schema migrations, indexes, and retention | Improve repeatability and long-term performance | Medium |
| P2 | Degraded-network strategy | Preserve context during connectivity loss | High |
| P3 | Design-system and documentation cleanup | Reduce UI drift and onboarding time | Medium |

Priority definitions:

- **P0 — Critical:** blocks safe feature expansion or incident use; complete first.
- **P1 — High:** reduces architectural, security, performance, or accessibility risk.
- **P2 — Planned capability:** delivers operator value after its P0/P1 dependencies are satisfied.
- **P3 — Continuous improvement:** improves maintainability, consistency, and long-term ownership.

Effort estimates are relative planning values and must be refined during technical discovery.

## P0 — Reliability foundations

### 1. Add automated API and browser tests

PHP linting exists, but there is no visible automated test suite. Add tests before broad refactoring.

**Recommended coverage**

- Unit tests for query validation, dates, normalization, aggregation, and geometry simplification.
- Repository tests against deterministic database fixtures.
- Contract tests for every `api/*.php` endpoint: status, headers, envelopes, errors, and required fields.
- Browser tests for load, refresh, ZIP/county switching, layers, filters, dialogs, playback, mobile navigation, and theme persistence.
- Automated accessibility scans and visual snapshots for desktop/mobile in both themes.

**Acceptance criteria**

- CI blocks PHP/JavaScript syntax errors, broken contracts, critical accessibility violations, and primary workflow regressions.
- Tests use fixtures rather than live public feeds.
- One documented local command runs the same checks as CI.

### 2. Make freshness, health, and degraded states explicit

Operators need a consistent answer to “Can I trust this value right now?”

**Recommended changes**

- Define per-feed thresholds for healthy, delayed, stale, and unavailable.
- Return source time, ingestion time, record count, status, and last success in shared metadata.
- Add a global health indicator with feed-level drill-down.
- Never replace valid content with an ambiguous zero after a failed request.
- Distinguish zero events, no data, stale data, and request failure.
- Display request IDs in expandable error details for support correlation.

**Acceptance criteria**

- Every KPI and layer communicates freshness or unavailable status.
- One failed feed does not stop unrelated feeds refreshing.
- Stale data retains its observation time and is unmistakably labeled.

### 3. Make deployments atomic and reversible

The architecture document identifies immutable releases as the target. Implement it.

**Recommended changes**

- Build versioned release directories and switch a `current` symlink only after validation.
- Run configuration, schema compatibility, lint, and tests before activation.
- Run health and representative endpoint checks after activation.
- Automatically restore the previous release if readiness fails.
- Prevent mixed-version PHP and assets from being served.
- Record version, commit, timestamp, and pipeline identity.

**Acceptance criteria**

- A failed deployment leaves the previous release online.
- Rollback is a documented and tested one-command operation.
- Health output reports application version and dependency readiness without secrets.

## P1 — Architecture, performance, and safety

### 4. Complete the shared HTTP and repository migration

Only the power domain currently uses the new repository architecture. Suggested migration order:

1. Overview and health.
2. Weather alerts and METAR/FAA.
3. Rivers and roads.
4. Air quality, news, gas, and radar.

For each endpoint, keep controllers thin, move SQL/normalization to repositories, use the standard response envelope, validate inputs through typed helpers, and document required fields, indexes, freshness, and failure modes. Remove transitional compatibility paths once deployment consistency is guaranteed.

**Acceptance criteria**

- All public endpoints use one HTTP/error contract.
- Endpoint controllers contain no substantial SQL.
- Server-side errors remain traceable by request ID.

### 5. Split the front end into testable modules

`assets/dashboard.js` currently mixes API calls, state, rendering, maps, charts, preferences, responsive UI, and event binding. Duplicate declarations and runtime function replacement increase regression risk.

**Suggested native ES modules**

- `api-client.js`: envelopes, timeout, retry, and cancellation.
- `store.js`: explicit application state transitions.
- `preferences.js`: versioned local-storage schema and migrations.
- `theme.js`: theme controls, state, and chart updates.
- `map.js`: Leaflet lifecycle, layers, legends, and selection.
- Domain modules for outages, alerts, aviation, rivers, roads, gas, and news.
- `ui.js`: panels, tabs, dialogs, toasts, and mobile navigation.
- `app.js`: startup and orchestration only.

**Acceptance criteria**

- No function is declared twice or replaced later at runtime.
- Modules expose small testable interfaces and minimize global state.
- Startup has one explicit sequence and centralized error handling.

### 6. Improve request and rendering efficiency

- Use timeouts and `AbortController` to cancel superseded requests.
- Prevent overlapping auto-refresh cycles.
- Retry only safe transient failures with bounded jitter.
- Add ETag/Last-Modified and cache headers to stable reference data.
- Separate slow-changing ZIP geometry from live outage metrics.
- Update Leaflet layers incrementally instead of rebuilding them when possible.
- Pause nonessential rendering and timers while the page is hidden.
- Measure payload, latency, render time, and memory before optimizing.

**Acceptance criteria**

- A slow response cannot overwrite newer state.
- Auto-refresh cannot create concurrent refresh storms.
- The map meets an agreed time-to-interactive budget on a representative field device and connection.

### 7. Complete a WCAG 2.2 AA accessibility audit

- Test all workflows with keyboard only.
- Add focus trapping and focus restoration to dialogs.
- Implement correct tab semantics and arrow-key behavior.
- Maintain visible focus and adequate touch targets.
- Never communicate status through color alone.
- Test contrast in both themes, including legends and charts.
- Respect `prefers-reduced-motion` for animation, transitions, playback, and smooth scrolling.
- Provide table/text alternatives for chart- or map-only information.

**Acceptance criteria**

- Primary workflows work without a mouse.
- Automated scans have no critical violations.
- Manual screen-reader checks cover status, tables, dialogs, and alerts.

### 8. Harden browser and API security

- Self-host third-party assets or pin them with Subresource Integrity and `crossorigin`.
- Add and test a strict Content Security Policy.
- Add content-type, referrer, permissions, framing, and HTTPS/HSTS protections.
- Restrict CORS to intended consumers.
- Rate-limit and cap expensive history/snapshot responses.
- Enforce a read-only, least-privilege database account.
- Add dependency and secret scanning to CI.
- Retain escaping for every external-feed value rendered as HTML.

**Acceptance criteria**

- Security headers pass automated checks and the app has no CSP violations.
- Public inputs have explicit type, length, range, and allowlist validation.

## P2 — Operational capability

### 9. Add operator-focused workflow improvements

**Candidates to validate with EOC operators**

- Saved views containing map extent, layers, filters, layout, and geography.
- Shareable URLs for a ZIP, county, time range, or incident view.
- Non-destructive acknowledgement and annotation of significant items.
- Shift-handoff exports summarizing conditions, stale feeds, changes, and notes.
- “What changed?” summaries since a prior refresh or comparison time.
- Configurable operational thresholds.
- Clear last-refresh, next-refresh, and refresh-in-progress states.

#### SPC Day 1–3 convective outlook map layers

Add current NOAA/NWS Storm Prediction Center convective outlook polygons to the Leaflet map using the official `SPC_wx_outlks` feature service:

- Service: `https://mapservices.weather.noaa.gov/vector/rest/services/outlooks/SPC_wx_outlks/FeatureServer`
- Day 1 categorical outlook: layer `1`.
- Day 2 categorical outlook: layer `9`.
- Day 3 categorical outlook: layer `17`.
- Add an **SPC Convective Outlook** layer toggle and a Day 1, Day 2, or Day 3 selector.
- Render General Thunder, Marginal, Slight, Enhanced, Moderate, and High polygons with standard SPC colors, readable borders, and a matching legend.
- Show risk category, issue time, valid period, outlook day, and NOAA/SPC source attribution in polygon popups.
- Preserve the selected outlook day, layer visibility, map extent, expanded records, and scroll position across manual and automatic AJAX refreshes.
- Treat an empty outlook, unavailable service, stale response, and request failure as distinct states; never leave an old outlook displayed as current without an explicit stale label.
- Initially implement categorical outlooks only. Evaluate separate tornado, hail, wind, probability, and conditional-intensity layers after operator testing to avoid excessive map controls.

**Acceptance criteria**

- Days 1–3 can be selected independently without changing the active outage view or other map layers.
- Outlook polygons refresh automatically without resetting operator context.
- The legend and popups identify the active day, risk category, valid period, source, and data age.
- NOAA/SPC attribution appears in the map and Data Sources dialog.
- Feed failure is visible and does not interrupt unrelated dashboard refresh jobs.

#### Official NWS radar with neighborhood-scale detail

Replace the RainViewer integration with official NOAA/NWS radar services and use a hybrid display appropriate to the current map scale:

- Regional/statewide source: NOAA/NWS time-enabled MRMS base reflectivity ImageServer at `https://mapservices.weather.noaa.gov/eventdriven/rest/services/radar/radar_base_reflectivity_time/ImageServer`.
- Neighborhood source: NOAA/NWS single-site WSR-88D Super Resolution Base Reflectivity (`SR_BREF`) WMS layers published through `https://opengeo.ncep.noaa.gov/geoserver/www/index.html`.
- Use the MRMS mosaic at statewide and regional zoom levels, then switch to the nearest suitable single-site radar at approximately zoom 9.
- For Maryland, support at least `KLWX` (Sterling, Virginia), `KDOX` (Dover, Delaware), `KCCX` (State College, Pennsylvania), and `KAKQ` (Wakefield, Virginia), with automatic selection and a manual override.
- Preserve radar visibility, selected site, opacity, animation frame, play/pause state, map extent, and other operator context across AJAX refreshes.
- Show the radar product, selected site, scan time, age, distance from the radar, and whether the view exceeds the product's native resolution.
- Keep streets, jurisdiction boundaries, incident markers, and warning polygons above the radar imagery.
- Allow the map to retain its normal zoom range, but warn or fade the MRMS mosaic above zoom 12 because additional zoom does not add radar detail.
- Treat the approximately 250-meter WSR-88D range resolution as neighborhood context, not house- or street-specific truth; radar beam width and altitude increase with distance from the site.
- Remove the RainViewer endpoint, branding, logo, and unused integration after the NWS replacement is validated.

**Data use and attribution**

- NWS radar data and imagery are generally public-domain U.S. government information and may be used without charge for lawful purposes.
- Identify NOAA/NWS as the source and do not imply government endorsement or affiliation.
- Do not present a modified dashboard rendering as an unaltered official NWS product.
- Treat NOAA and NWS names and visual identifiers as protected marks; use them only for permitted source identification.
- Suggested notice: “Radar data: NOAA/NWS Multi-Radar Multi-Sensor System and WSR-88D network. Display adapted by the Chesapeake Operations Dashboard; not an official NWS product.”
- The public services are provided as-is and without an uptime guarantee; implement timeouts, stale-data labeling, bounded retry, and degraded-state behavior.

**Acceptance criteria**

- Current NWS MRMS radar renders at regional scales and the appropriate single-site `SR_BREF` layer renders at neighborhood scales.
- Radar source changes do not reset the active outage view, other layers, filters, expanded records, animation state, or scroll positions.
- The UI always displays source, product, scan time, age, site, and resolution limitations.
- Missing, delayed, or failed radar data is visibly distinguished from clear weather.
- RainViewer is no longer requested or listed after the NWS implementation is accepted.
- NOAA/NWS attribution and the non-official-product notice appear in the map and Data Sources dialog.

Avoid controls that add cognitive load without evidence from operator observation.

### 10. Version and maintain the database schema

- Add version-controlled forward migrations.
- Document source, ownership, units, timezone, null meaning, and retention for every table.
- Validate indexes with real query plans for current, latest-per-area, range, and snapshot queries.
- Partition/archive history only when measured growth warrants it.
- Detect duplicate current rows, impossible percentages, invalid coordinates, future timestamps, and broken geometry.
- Define and test backup restoration and recovery objectives.

**Acceptance criteria**

- Version control can reproduce a new environment schema.
- Deployment checks migration compatibility.
- Retention and restoration procedures are tested.

### 11. Design for degraded connectivity

- Self-host assets required to render the application shell.
- Cache last successful responses with timestamps and strict size limits.
- Show an explicit offline/degraded banner; never imply cached data is live.
- Add a service worker only after invalidation and emergency-update behavior are defined.
- Evaluate an approved local tile service where public internet is unreliable.

**Acceptance criteria**

- Loss of one CDN does not blank the dashboard.
- Cached information clearly shows age and source.
- Live recovery needs no manual cache clear.

## P3 — Maintainability and documentation

### 12. Establish a small design system

Consolidate colors and translucent fills into semantic tokens for surfaces, interaction, selection, focus, overlays, and severity. Document buttons, inputs, cards, tables, tabs, dialogs, toasts, legends, and charts in both themes. Add a regression matrix for viewport, state, and severity combinations. Use `prefers-color-scheme` as an initial default while preserving explicit operator choice.

### 13. Improve engineering and operations documentation

Add a fixture-based local quick start, configuration reference, API/OpenAPI contracts, data-source ownership, stale-feed and dependency-failure runbooks, rollback and restore procedures, architecture decision records, a release checklist, and a compatibility policy.

## Detailed capability requirements

This section elaborates the priority initiatives above. Where requirements overlap, the stricter reliability, security, accessibility, freshness, and audit requirement applies.

### CAP-01 — Feed health and freshness

- Show source observation time, dashboard ingestion time, record count, and last successful update for every feed.
- Classify each feed as healthy, delayed, stale, or unavailable using documented thresholds.
- Clearly distinguish live data, retained stale data, a valid zero-event response, an empty response, and a failed request.
- Never allow a feed failure to appear as zero incidents or clear weather.

### CAP-02 — Front-end consolidation

- Remove duplicate function declarations, compatibility overrides, and late runtime function replacement from `assets/dashboard.js`.
- Separate application state, API requests, map layers, outages, weather/radar, aviation, roads/rivers, preferences, and UI restoration into testable modules.
- Use one explicit startup path, one refresh coordinator, and one source of truth for active view and layer state.

### CAP-03 — Refresh concurrency and response ordering

- Prevent overlapping automatic and manual refresh cycles with a shared refresh lock.
- Add request timeouts and `AbortController` cancellation for superseded requests.
- Prevent an older response from overwriting newer application state.
- Retry only safe transient failures using bounded exponential backoff and jitter.
- Preserve active tabs, map extent, layer visibility, filters, selections, expanded records, animation state, and scroll positions.

### CAP-04 — Workflow regression tests

**Add browser tests proving that**

- ZIP view remains ZIP view after manual and automatic refresh.
- County view, current selections, filters, expanded records, and scroll positions persist.
- Baltimore City and Baltimore County remain separate features and data records.
- Virginia independent cities resolve independently using county-equivalent FIPS codes.
- Failed or expired test alerts cannot remain presented as current operational alerts.
- Mobile and desktop layer controls produce the same map state.
- Radar, warning, and SPC layers do not reset unrelated outage or operator state.

### CAP-05 — Configuration and credential security

- Move database credentials and other secrets outside the web-accessible project tree into environment variables or server-managed secret files.
- Rotate credentials that may have been committed, copied, logged, or otherwise exposed.
- Use a read-only, least-privilege database account for public dashboard queries.
- Add automated secret scanning and document the emergency credential-rotation procedure.

### CAP-06 — Active NWS warning polygons

Add official NWS polygon layers for Tornado, Severe Thunderstorm, Flash Flood, and Special Marine Warnings above radar imagery.

- Show warning type, issuing office, sent/effective/expiration times, expiration countdown, and source link.
- Highlight impact tags such as `CONSIDERABLE`, `CATASTROPHIC`, `DESTRUCTIVE`, or confirmed tornado wording when supplied by the official product.
- Remove cancelled and expired revisions promptly while preserving an auditable change event.
- Keep warning polygons visually distinct from SPC outlooks and county boundaries.

### CAP-07 — Unified weather-layer controls

- Group NWS radar, active warnings, SPC Days 1–3, and weather alerts under one weather-layer control.
- Provide a shared legend, opacity controls, freshness display, and layer-specific failure indicators.
- Keep warnings above radar and operational point markers above filled weather polygons.
- Avoid enabling too many hazard sublayers by default; validate defaults with operators.

### CAP-08 — Winter weather, transportation, office status, and local observations

Add an integrated winter-weather and continuity capability using authoritative sources for weather-related road conditions, Maryland state-office operating status, local weather stations, and snow-emergency plans.

**Weather-related road conditions**

- Extend the existing Maryland road feed beyond closures to include snow/ice coverage, treatment status, travel restrictions, disabled vehicles, flooding, visibility, and weather-related incidents when the authoritative source provides them.
- Distinguish observed roadway conditions, agency assessments, automated sensor values, forecasts, and operator-entered reports.
- Display affected route, direction, limits, jurisdiction, condition category, severity, source, observation time, ingestion time, and last confirmation.
- Add map styling for clear/wet, partially covered, snow covered, ice, flooding, low visibility, impassable, and unknown conditions without relying on color alone.
- Support route, county, condition, severity, and age filters plus a list/table alternative to the map.
- Automatically expire or mark unconfirmed road-condition records stale according to source-specific thresholds; never interpret a missing update as a cleared roadway.

**Live traffic cameras**

- Ingest the authoritative Maryland iMAP/CHART traffic-camera inventory, including stable camera identifier, route, location description, jurisdiction, latitude/longitude, direction, status, and official live-image or stream URL.
- Add a camera map layer with clustering at regional scales and individual camera markers at local scales.
- Show the latest available image, source, camera direction, retrieval time, image age, and unavailable/offline status in an accessible popup and list view.
- Support route, county, direction, operational status, and proximity filters plus a “cameras in current map extent” option.
- Refresh thumbnails at a conservative source-approved interval with cache busting, request cancellation, concurrency limits, and backoff; do not refresh off-screen cameras unnecessarily.
- Treat a camera location as approximate and never infer roadway conditions automatically from an image without a separately approved and validated analytic process.
- Do not record, archive, redistribute, or proxy continuous camera imagery unless MDOT SHA/CHART terms, privacy review, storage security, retention, and bandwidth limits explicitly permit it.
- Preserve selected camera, filters, map extent, popup state, and scroll position across AJAX refreshes and saved views.

**MDOT SHA S.T.O.R.M. operations**

- Integrate the official MDOT SHA S.T.O.R.M. active-vehicle location feed, which currently presents near-real-time active vehicles and approximately 30 minutes of public history.
- Display current vehicle position, observation time, age, heading and operational attributes only when supplied by the authoritative feed; do not infer treatment activity from movement alone.
- Provide current-vehicle count, active districts/regions, last successful poll, feed freshness, and a map trail limited to the source-authorized history window.
- Visually distinguish current, delayed, stale, and unavailable vehicle observations and remove expired trails without presenting disappearance as completion of road treatment.
- Apply map clustering or canvas rendering at statewide scales to prevent large vehicle counts from degrading field-device performance.
- Preserve S.T.O.R.M. layer visibility, selected vehicle, history visibility, filters, map extent, and event context across refreshes.
- Respect all MDOT SHA source disclaimers, public-display limitations, location generalization or delay, attribution, request-rate limits, and downstream-use restrictions.
- Do not use public vehicle locations for personnel performance monitoring, routing instructions, or safety-critical dispatch decisions.

**Maryland state-office operating status**

- Ingest the authoritative Maryland state-government operating-status source for open, delayed opening, liberal leave, unscheduled leave/telework, early dismissal, closed, and status unavailable.
- Show the exact official wording, affected region or facilities, effective period, publication time, source link, and last successful poll.
- Preserve revisions and status transitions for event timelines, shift handoff, and after-action reporting.
- Clearly separate state-office status from county government, courts, schools, federal offices, and private-employer decisions.
- Do not infer a closure from weather severity or another organization's decision.

**Local weather-station observations**

- Support approved public, partner, and locally operated stations with stable station identifiers and documented ownership.
- Ingest temperature, dew point, relative humidity, wind direction/speed/gust, pressure, precipitation, snow depth where available, visibility, pavement/road temperature where available, battery/communications health, and observation time.
- Store station latitude, longitude, elevation, sensor capabilities, calibration/maintenance metadata, source timezone, and active/inactive state.
- Apply automated quality checks for impossible values, frozen sensors, repeated observations, clock drift, abrupt spikes, missing units, and stale communications.
- Display station age and quality status prominently; do not combine unofficial personal stations with calibrated agency stations without a visible source-quality distinction.
- Provide current map popups, station tables, sparklines, historical charts, and CSV/JSON export.

**Snow-emergency plans**

- Track snow-emergency plan status separately for Maryland State Police barracks areas and any county or municipal plans supported by authoritative sources.
- Support jurisdiction, plan level/phase, declared time, effective time, lifted time, declaring authority, restrictions, official instructions, source URL, and last verification.
- Show declared, upgraded, downgraded, lifted, expired, stale, and unavailable states with append-only transition history.
- Map each active plan to an authoritative geography; use stable jurisdiction identifiers and do not assume county boundaries when a barracks or municipal service area differs.
- Present the plan's official restrictions and definitions rather than translating levels into unsupported travel bans.

**Database and integration requirements**

- Add version-controlled migrations for `road_condition_observations`, `traffic_cameras`, `traffic_camera_health`, `storm_vehicle_observations`, `state_office_status_history`, `weather_stations`, `weather_station_observations`, `snow_emergency_plans`, and `snow_emergency_plan_history`, or equivalent normalized tables.
- Store source identifiers, observation/effective times, ingestion time, quality/freshness state, source URL, raw-source checksum, and revision identity where available.
- Index current-by-geography, latest-by-source, active-plan, station/time-range, route/time-range, and event/time queries.
- Associate material changes and selected observations with active operational events without duplicating unchanged records.
- Add feed-specific health thresholds and expose unavailable, delayed, stale, and healthy states through the common health contract.
- Preserve selected layers, jurisdictions, routes, stations, filters, expanded records, chart ranges, and scroll positions across AJAX refreshes and saved views.

**Acceptance criteria**

- Operators can view current weather-related road conditions and distinguish them from ordinary construction or non-weather incidents.
- Operators can locate and open live CHART traffic cameras, see image age and camera status, and distinguish unavailable imagery from a clear roadway.
- Operators can view the current public MDOT SHA S.T.O.R.M. vehicle picture and authorized short history with explicit timestamps, freshness, source limitations, and no unsupported treatment inference.
- Maryland state-office status displays exact authoritative language, effective time, source, and freshness without inference.
- Local station observations expose units, source, quality, and age, and invalid or stale readings cannot appear current.
- Active snow-emergency plans appear with the correct authority, geography, restrictions, transition history, and official source.
- Changes can be linked to an active event and included in timelines, handoffs, situation reports, and closeout exports.
- Failure of any one winter-weather feed does not interrupt unrelated dashboard refreshes or clear the last known state without a stale indication.

### CAP-09 — Saved views and incident bookmarks

- Save named combinations of map extent, zoom, active layers, opacity, filters, ZIP/county selection, panel layout, and weather outlook day.
- Generate shareable URLs for approved non-sensitive view state.
- Version the saved-view schema and handle incompatible preferences safely.
- Never embed credentials, private notes, or sensitive incident data in a shareable URL.

### CAP-10 — Incident and event lifecycle tracking

Allow an authorized operator to start an operational event, track conditions and decisions throughout its lifecycle, and formally close the event with an auditable record.

**Event workflow**

- Create an event with a unique identifier, name, type, operational status, severity, description, lead agency, geographic scope, start time, creator, and optional expected end time.
- Capture a baseline snapshot when the event starts, including active outages, warnings, alerts, roads, rivers, aviation conditions, radar/SPC context, feed health, map extent, layers, and selected geographies.
- Support lifecycle states such as Draft, Monitoring, Active, Stabilizing, Recovery, Closed, and Cancelled with explicit transition timestamps and operator attribution.
- Continuously associate feed observations and material “What changed?” records with the active event without copying every unchanged dashboard response.
- Allow timestamped situation updates, operator notes, objectives, decisions, actions, assignments, links, and attachments with edit history rather than destructive replacement.
- Add milestones and configurable operational thresholds, including first impact, peak impact, restoration targets, warning issuance, road closures, and return-to-normal indicators.
- Permit more than one event to exist, but require an explicit active event context before notes, assignments, or manual annotations are recorded.
- Close an event with actual end time, final status, closeout summary, unresolved items, recovery actions, and final snapshot; reopening must create an audited state transition.
- Generate event timelines, shift-handoff reports, situation reports, maps, outage trend exports, and final after-action data packages.
- Preserve event context across refreshes, saved views, browser navigation, and approved shareable URLs without exposing sensitive notes.

**Database and migration requirements**

- Add version-controlled forward migrations rather than creating tables dynamically at runtime.
- Create an `operational_events` table for stable identity and current lifecycle state.
- Create an append-only `operational_event_status_history` table recording every transition, timestamp, actor, reason, and prior/new state.
- Create `operational_event_updates` for situation updates, notes, objectives, decisions, and closeout summaries with authorship and revision metadata.
- Create `operational_event_actions` for assignments, owners, due dates, priority, status, completion time, and resolution notes.
- Create `operational_event_feed_links` or snapshot references that associate existing outage, alert, warning, road, river, aviation, radar, and SPC records with an event using source identifiers and observation timestamps.
- Create `operational_event_snapshots` for baseline, milestone, peak, handoff, and closeout summaries; store normalized summary metrics and references rather than duplicating large geometry unless required for reproducibility.
- Create `operational_event_geographies` using state FIPS, county-equivalent FIPS, and normalized five-digit ZIP keys.
- Create an attachment metadata table only if an approved file-storage, malware-scanning, size-limit, access-control, backup, and retention design exists; do not store arbitrary uploads directly in public web directories.
- Use foreign keys, indexes for event/time/status/geography queries, UTC storage with explicit display timezone, immutable created timestamps, and nullable closed timestamps.
- Define role-based permissions for creating, activating, updating, closing, reopening, exporting, and administering events.
- Record request IDs and audit metadata for every write while excluding credentials and unnecessary sensitive content from logs.
- Define event, note, attachment, and snapshot retention; legal/public-record requirements must be approved by the responsible authority before production use.
- Include event tables in backup, restoration, integrity checks, and disaster-recovery tests.

**Acceptance criteria**

- An authorized operator can start an event and immediately see its baseline conditions and active event banner.
- Automatic refresh continues updating live feeds while preserving event context and associating only relevant changes with the event.
- Every status transition and manual change is attributable and recoverable from append-only history.
- Operators can filter the timeline by feed, geography, update type, assignment, and time range.
- Closing an event records a final snapshot and summary without deleting its history.
- Reopening, cancellation, and correction workflows remain auditable.
- Event exports reproduce timestamps, metrics, source references, geography identifiers, authorship, and data-quality state.
- Unauthorized or anonymous users cannot perform event writes.

### CAP-11 — State, county, and ZIP-code outage trends

Add historical outage trend views that let operators compare customer outages over time by state, county, or ZIP code.

- Provide Statewide, County, and ZIP Code scope selectors with ranges such as 24 hours, 7 days, 30 days, 90 days, and one year.
- Plot customers out, customers served, and percent out; allow operators to switch metrics without losing the selected geography or time range.
- Show current value, peak value and time, average, net change, restoration percentage, and duration above configurable operational thresholds.
- Support one or more county or ZIP-code series for comparison while limiting the maximum number of simultaneous lines to preserve readability and performance.
- Link map and chart selection so choosing a county or ZIP code updates the trend, and selecting a chart point can show the corresponding historical map snapshot when geometry and metrics are available.
- Distinguish observed points from gaps, interpolated display segments, stale source periods, and feed failures; never convert missing records into zero outages.
- Preserve selected state, counties, ZIP codes, metric, time range, chart zoom, and comparison state across AJAX refreshes and saved views.
- Provide accessible tabular data and CSV/JSON export with source timestamps, ingestion timestamps, timezone, and geography identifiers.
- Begin with Maryland statewide, county, and ZIP-code history. Add Delaware, Pennsylvania, Virginia, and West Virginia only after equivalent authoritative outage feeds, customer denominators, refresh cadence, and licensing are documented.
- Store historical measurements with stable state FIPS, county-equivalent FIPS, and normalized five-digit ZIP keys so Baltimore City and Virginia independent cities remain distinct.
- Document whether ZIP geometry represents postal ZIP codes or Census ZCTAs, track boundary-vintage changes, and avoid implying that customer-service territories exactly match ZIP polygons.
- Define retention, aggregation, and downsampling rules: retain high-resolution recent observations and use documented hourly/daily summaries for longer ranges.

**Acceptance criteria**

- Operators can display Maryland statewide history or select an individual Maryland county or ZIP code without reloading the page.
- Counts and percentages use the correct customer denominator for each observation and geography.
- County-equivalent geographies are keyed by FIPS rather than ambiguous names, and ZIP codes remain zero-padded five-character identifiers.
- Missing or stale periods are visibly represented and cannot be mistaken for restorations.
- Automatic refresh appends or updates the latest point without resetting chart context.
- Exported values match the plotted series and include enough metadata for audit and shift handoff.

### CAP-12 — “What changed?” operational summaries

**After each successful refresh, summarize material changes such as**

- New, upgraded, downgraded, cancelled, or expired warnings.
- Outage increases, restorations, and newly affected ZIP codes or counties.
- Roads newly closed or reopened.
- Airport flight-category and FAA advisory changes.
- River gauges crossing action or flood thresholds.
- SPC categorical-risk changes affecting the Mid-Atlantic region.

Allow operators to compare against the previous refresh, a selected time, or shift handoff without treating missing feed data as a real-world change.

### CAP-13 — Accessibility and field-device operation

- Make every primary workflow keyboard operable and provide visible focus states.
- Announce refresh, degraded-feed, new-warning, and stale-data status through accessible live regions without excessive repetition.
- Respect reduced-motion preferences for radar animation, outage pulses, map movement, and transitions.
- Provide high-contrast map legends and non-color indicators for severity and flight category.
- Maintain large touch targets and readable controls on tablets and phones used in the field.

### Recommended implementation order

1. Feed health and freshness.
2. Refresh locking, cancellation, and response ordering.
3. Workflow regression tests.
4. Credential and configuration hardening.
5. Front-end modularization.
6. Active NWS warning polygons.
7. Official NWS radar and SPC outlook layers.
8. Winter-weather roads, live traffic cameras, MDOT SHA S.T.O.R.M., office status, local stations, and snow-emergency plans.
9. Incident and event lifecycle tracking with schema migrations and access control.
10. State, county, and ZIP-code outage trends.
11. Saved views and incident bookmarks.
12. “What changed?” summaries.
13. Accessibility and field-device validation.

## Delivery roadmap

### First 30 days

- Establish fixtures and API contract tests.
- Add browser smoke tests for load, refresh, mobile navigation, and themes.
- Define freshness thresholds and degraded-state UI.
- Add request cancellation and prevent overlapping refreshes.
- Implement atomic deployment checks and rehearse rollback.

### Days 31–60

- Migrate overview, health, alerts, and aviation endpoints.
- Split API, preferences, theme, and UI code from the monolith.
- Add security headers, scanning, and pinned/self-hosted critical assets.
- Complete keyboard, focus, motion, contrast, and screen-reader fixes.

### Days 61–90

- Separate geometry from metrics and optimize measured bottlenecks.
- Add migrations, query-plan checks, integrity monitoring, and retention rules.
- Pilot saved views and shift-handoff summaries with operators.
- Test degraded networking and select a resilient basemap strategy.

### Capability delivery after day 90

- Implement active NWS warning polygons, followed by official NWS radar and SPC Days 1–3.
- Pilot winter-road conditions, traffic cameras, S.T.O.R.M., office status, local stations, and snow-emergency plans with source owners.
- Implement event lifecycle tracking only after authentication, authorization, audit, migration, backup, and records-retention controls are approved.
- Deliver outage trends using validated historical denominators and explicit missing-data semantics.
- Pilot saved views, change summaries, handoff exports, and field-device workflows with EOC operators before broad release.

## Delivery governance

Every implementation initiative must have:

- A product owner and technical owner.
- An identified operational user and source-system owner.
- Documented dependencies, data rights, source limitations, freshness thresholds, and failure behavior.
- Security, privacy, accessibility, records-retention, and disaster-recovery review proportional to risk.
- Version-controlled schema and configuration changes with rollback instructions.
- Test evidence mapped to the initiative's acceptance criteria.
- Deployment, monitoring, support, and deprecation plans.

An initiative is ready for production only when:

1. Authoritative-source access and downstream-use terms are documented.
2. Healthy, delayed, stale, unavailable, empty, and zero-event states are tested.
3. Automatic refresh preserves operator context and cannot overwrite newer state with an older response.
4. Accessibility and representative field-device checks pass.
5. Observability, alerting, rollback, backup, and support ownership are established.
6. Operator acceptance is recorded for controls, terminology, defaults, legends, and exports.

## Program measures of success

- Dashboard availability and error-free session rate.
- Feed freshness compliance and stale-data duration.
- API p50/p95/p99 latency and error rate.
- Time to first usable map and complete refresh.
- Payload size and browser memory on representative devices.
- Deployment success, rollback duration, and change-failure rate.
- Contract, browser, accessibility, and visual-test pass rate.
- Operator time to identify a significant change and complete a handoff.
- Incidents where stale, missing, or conflicting data was misinterpreted.

## Recommended next milestone

Start with automated tests and feed-freshness semantics before a large front-end rewrite. They provide immediate operational protection and make every later architectural change safer to deliver.
