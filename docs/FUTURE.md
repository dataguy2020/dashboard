# Chesapeake Operations Dashboard — Future Roadmap

This roadmap separates improvements that strengthen operational reliability from features that add decision-making value. Priorities should be revisited with dispatch, emergency-management, public-information, and technical operators.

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
- Add official NWS weather-alert polygons as a separately toggleable layer. Show the alert type, severity, effective/expiration time, source link, and most recent CAP revision; never infer a polygon when the alert feed provides text-only areas.
- Add map clustering for dense point layers and a layer-specific search/filter panel.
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

- Show the official NWS alert polygon when it is available, clearly distinguishing it from text-only areas.
- Group related CAP revisions and display the most recent revision, change time, and changed fields.
- Add an alert timeline with issued, effective, expiration, cancellation, and update events.
- Add optional NWS forecast discussion and local forecast links as source references, not as fabricated interpretation.

## Priority 3 — Event capture and reporting

### Event workspace

- Add event objectives, incident/reference number, operational period, lead agency, geographic scope, and event tags.
- Allow an event owner to select which sources and map layers are included in snapshots and reports.
- Add a chronological operational timeline with manually entered decisions, public-information releases, EOC status changes, requests for assistance, and restoration milestones.
- Add annotations to snapshots explaining why a spike, alert update, or operational decision matters.
- Add a comparison view between any two event snapshots.

### Automated event intelligence

- Add event-specific thresholds that trigger an additional snapshot outside the normal capture interval, such as a major outage increase, a new severe weather alert, or a flood-category escalation.
- Generate a concise automated “operational change summary” from source-backed differences between snapshots; retain links to the underlying records.
- Add an event completeness checklist before closure: start/end time, scope, key impacts, mitigation actions, timeline entries, and report review.
- Add retention settings and an export/archive workflow for completed events.

### Professional reports

- Add a report template selector: executive summary, operational briefing, public-information briefing, and after-action report.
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

- Expand river coverage from Maryland to the validated PA/MD/VA/WV/DC/DE NWPS regional cache after the NiFi migration has passed controlled production validation.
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

## Recommended sequencing

1. Complete data-quality, source-health, endpoint resilience, and visual regression testing.
2. Add change detection, map filtering/timelines, and stronger event-capture controls.
3. Improve professional report templates and event after-action exports.
4. Add notifications and collaboration integrations after defining recipients, escalation policy, and security requirements.
5. Expand data coverage only after each new source has an authoritative schema, freshness expectation, ownership, and documented limitations.

## Guardrails for all future work

- Never hard-code operational values or fabricate missing source fields.
- Keep county statewide outage totals and ZIP outage context separate to avoid double-counting.
- Preserve source provenance, observation time, freshness, and documented calculations.
- Treat authentication, permissions, and external sharing as separate approved work; do not introduce account features by default.
- Validate new SQL against the authoritative schema and test failure, stale-data, empty-data, desktop, tablet, and mobile behavior before release.
