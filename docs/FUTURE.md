# Chesapeake Operations Dashboard — Future Roadmap

This roadmap separates improvements that strengthen operational reliability from features that add decision-making value. Priorities should be revisited with dispatch, emergency-management, public-information, and technical operators.


## Completed work — August 2026

- [x] Implemented the regional NWPS river pipeline for **PA, MD, VA, WV, DC, and DE**. The NiFi catalog uses the Mid-Atlantic NOAA Water API bounding box, caches active gauges, and polls cached gauge StageFlow data every 10 minutes.
- [x] Validated the complete regional catalog: **1,279 active gauges** (DC 8, DE 19, MD 213, PA 353, VA 496, WV 190). Every active gauge had a successful StageFlow poll in the production validation run. A smaller number of gauges with current records is expected when NOAA returns no observed or forecast value.
- [x] Added regional river API and dashboard support, including six-state filtering, a river-state selector, and consistent flood-status colors/legends on every map that displays gauges.
- [x] Preserved last-known-good StageFlow data when an individual NOAA response has no usable observation or forecast, and record that condition as valid no-data rather than a pipeline failure.
- [x] Fixed large database writes by retaining raw NOAA payloads only in the current-record table instead of duplicating them for each history row.
- [x] Added official NWS weather-alert polygons as a toggleable map layer when alert geometry is available.
- [x] Added event objectives and incident/reference-number support, automatic/manual event snapshots, event comments with JPEG attachments, JSON export, and the four PDF report templates (executive, operational, public-information, and after-action).

## Priority 1 — Reliability and operational clarity

### Source-quality controls

- Add source-specific freshness targets and visible countdowns, such as county outages expected every 10 minutes and gas prices expected daily or weekly.
- Record ingestion failures, retry counts, and the last successful poll for every source in System Health.
- Add alerting when a source becomes stale, fails repeatedly, or returns an unexpected record-count change.
- Show a clear `Last known good` indicator whenever a view is using retained data after a source failure.

### Data validation and auditability

- Add automated checks for duplicate alerts, impossible timestamps, negative outages, abrupt customer-count changes, invalid coordinates, and empty source payloads.
- Add an operator-facing data-quality panel that explains exclusions and corrections instead of silently hiding records.
- Provide a downloadable validation bundle for a selected time period: source timestamps, record counts, SQL checks, and ingestion status.
- Standardize all source timestamps as UTC in storage and render them consistently as Eastern Time in the dashboard and reports.

### Dashboard resilience

- Isolate non-critical API failures so one unavailable source does not degrade the entire dashboard refresh.
- Add per-card loading, empty, stale, and error states with a retry action.
- Add browser-side telemetry for JavaScript/API errors and a server-side application error dashboard.
- Add a lightweight automated health check for every public dashboard endpoint.

## Priority 2 — Better situational awareness

### Geographic operational picture

- Add a map timeline slider for county outages, ZIP outages, road closures, rivers, weather alerts, and airport conditions where historical geometry/data is available.
- Add an optional live weather-radar layer using an authoritative radar tile/service provider, with the radar observation time, refresh time, attribution, and availability state displayed on the map.
- [x] Add official NWS weather-alert polygons as a separately toggleable layer. The dashboard now shows feed-provided geometry and does not infer polygons for text-only areas.
- Extend alert popups with an explicit source link and most-recent CAP revision metadata.
- [x] Add a layer-specific state filter for regional river gauges and a flood-status map legend.
- Add map clustering for dense point layers and layer-specific search/filter controls for the remaining map layers.
- Add county and ZIP comparison tools: current outage count, percent out, change since the previous snapshot, and rank.
- Add optional municipal, legislative district, emergency-management zone, and watershed overlays only when authoritative boundary data is available.
- Add a map permalink that preserves selected layers, location, zoom, time range, and filters.

### Trends and change detection

- Add change indicators to KPIs: increase/decrease since the previous observation and since one hour ago.
- Add outage velocity charts showing customers restored and customers newly out over time.
- Add a timeline correlating weather alerts, road closures, river-stage changes, FAA impacts, and outage peaks.
- Add threshold-driven operational callouts, for example a county crossing a defined outage percentage or a gauge entering a new flood category.
- Add “what changed since last refresh?” summaries for operators returning to the dashboard.

### Weather and alert intelligence

- [x] Show the official NWS alert polygon when it is available, clearly distinguishing it from text-only areas.
- Group related CAP revisions and display the most recent revision, change time, and changed fields.
- Add an alert timeline with issued, effective, expiration, cancellation, and update events.
- Add optional NWS forecast discussion and local forecast links as source references, not as fabricated interpretation.

## Priority 3 — Event capture and reporting

### Event workspace

- [x] Add event objectives and an incident/reference number.
- Add operational period, lead agency, geographic scope, and event tags.
- Allow an event owner to select which sources and map layers are included in snapshots and reports.
- Add a chronological operational timeline with manually entered decisions, public-information releases, EOC status changes, requests for assistance, and restoration milestones.
- [x] Preserve event comments and JPEG attachments with event reporting.
- Add annotations directly to individual snapshots explaining why a spike, alert update, or operational decision matters.
- Add a comparison view between any two event snapshots.

### Automated event intelligence

- Add event-specific thresholds that trigger an additional snapshot outside the normal capture interval, such as a major outage increase, a new severe weather alert, or a flood-category escalation.
- Generate a concise automated “operational change summary” from source-backed differences between snapshots; retain links to the underlying records.
- Add an event completeness checklist before closure: start/end time, scope, key impacts, mitigation actions, timeline entries, and report review.
- Add retention settings and an export/archive workflow for completed events.

### Professional reports

- [x] Add a report template selector: executive summary, operational briefing, public-information briefing, and after-action report.
- Include configurable report sections for peak county and ZIP outages, peak maps with legends/timestamps, weather timeline, road impacts, river impacts, airport impacts, gas-price context, and notable news/public information.
- Add an appendix with source freshness, definitions, validation SQL, and known data limitations.
- Add organization logo, report title, incident number, preparer, distribution classification, and revision history fields.
- Create accessible PDF exports with searchable text, labeled charts, map legends, and a JSON data attachment for reproducibility.

## Priority 4 — Notifications and collaboration

- Add configurable notifications for selected thresholds and source failures through email, Teams, Slack, or webhook integrations.
- Support quiet hours, escalation rules, deduplication, and acknowledgement tracking.
- Add a daily operational digest and an event-specific scheduled briefing.
- Add shareable read-only event/report links only if an appropriate access-control design is later approved.
- Add an operator handoff view that summarizes active issues, latest changes, stale sources, and open events.

## Priority 5 — Coverage and new authoritative data sources

- [x] Expand river coverage from Maryland to the validated PA/MD/VA/WV/DC/DE NWPS regional cache. Production validation confirmed 1,279 active gauges and successful StageFlow polling in every covered jurisdiction.
- Add utility/company outage data only where an authoritative utility dimension and permission to ingest it are available; do not infer utilities from county/ZIP totals.
- Add evacuation routes, shelter status/capacity, emergency declarations, public-school/government operating status, and 511 traffic incidents only from authoritative feeds.
- Add critical-facility status only after confirming data governance, sensitivity, refresh frequency, and access requirements.
- Add county/local public-information feeds with source attribution, publication time, and duplicate-story handling.

## Priority 6 — Performance, accessibility, and usability

- Add server-side pagination and geographic bounding-box queries for large map datasets.
- Cache stable boundaries and reference data separately from live operational observations.
- Add an accessibility review: keyboard map controls, contrast, focus management, screen-reader chart summaries, and downloadable tabular alternatives.
- Add a compact command-center mode for wall displays and a print-optimized operational briefing mode.
- Add saved display presets for EOC, public information, transportation, utilities, and leadership audiences.
- Add automated responsive visual regression tests at 320, 375, 390, 430, 768, 1024, 1280, 1440, and 1920 pixels.

## Newly recommended follow-ups from the regional NWPS rollout

### Priority 1 — Operate and monitor the new regional service

- Add an NWPS System Health card with per-state active-gauge count, successful/failed polls, valid no-data count, current-data count, and freshness of the most recent successful poll.
- Alert only on genuine failures or stale polls; treat NOAA responses with no observed/forecast values as valid no-data. Make the distinction visible in gauge popups and health views.
- Add rate-limit/backoff telemetry and response-size monitoring for the NOAA StageFlow calls. Keep a guardrail against oversized database packets and preserve raw payloads only where they are needed.
- Add database indexes and retention rules for `nwps_poll_runs`, `nwps_stageflow_current`, and StageFlow history before longer-term regional retention increases table size.

### Priority 2 — Keep the map responsive and explainable

- Add server-side state, bounding-box, and pagination parameters to the river endpoint before loading substantially more gauges or historical rows.
- Cluster dense gauge markers and expose a map filter for flood category, no-data/unknown status, and freshness.
- In each river popup, show the observation timestamp and a plain-language reason for `Unknown` (for example, `No current NOAA stage or forecast returned`) so it is not confused with a failed pipeline.
- Extend event snapshots and reports from Maryland-only river coverage to the full PA/MD/VA/WV/DC/DE regional footprint.

### Priority 3 — Continue the operational roadmap

- Add alert revision/source metadata, event-specific capture thresholds, snapshot annotations, and the remaining event metadata fields.
- Complete automated endpoint checks, accessibility review, responsive visual regression testing, and map timeline work before expanding to additional external sources.

## Recommended sequencing

1. Operationalize the completed NWPS regional service: per-state health, freshness/failure alerts, response-size guardrails, and database retention/index review.
2. Keep the regional map fast and clear: server-side bounding-box/state queries, clustering, category/freshness filters, and explicit no-data explanations.
3. Complete remaining data-quality, endpoint-resilience, accessibility, and responsive visual-regression work.
4. Add change detection, timelines, event-specific capture thresholds, snapshot annotations, and the remaining event-workspace fields.
5. Add notifications and further data coverage only after ownership, escalation policy, authoritative schemas, freshness expectations, and limitations are documented.

## Guardrails for all future work

- Never hard-code operational values or fabricate missing source fields.
- Keep county statewide outage totals and ZIP outage context separate to avoid double-counting.
- Preserve source provenance, observation time, freshness, and documented calculations.
- Treat authentication, permissions, and external sharing as separate approved work; do not introduce account features by default.
- Validate new SQL against the authoritative schema and test failure, stale-data, empty-data, desktop, tablet, and mobile behavior before release.
