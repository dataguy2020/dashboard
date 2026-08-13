# Changelog

## 5.0.1 — 2026-08-13

- Updated release metadata and browser asset cache-busting references.

## 5.0.0 — 2026-08-12

### Added

- Made ZIP-code power outages the primary operational view, with a ZIP choropleth, ZIP/county view selector, search, sorting, direct map and table selection, coverage reporting, and selected-ZIP summaries.
- Added current and historical ZIP outage support using `md_power_outages_zip_current`, `md_power_outages_zip_history`, and ZIP boundary geometry.
- Added ZIP-specific and statewide outage history, historical ZIP snapshots, and map playback with selectable ranges, scrubbing, play/pause, speed controls, and return-to-live behavior.
- Added shared HTTP endpoint, JSON response, and query-parameter helpers, plus a dedicated `PowerOutageRepository` to centralize outage queries, normalization, aggregation, and geometry simplification.
- Added a consistent response envelope and request ID header for migrated power endpoints while preserving their public paths.
- Added optional municipal-boundary overlays for Pennsylvania, Virginia, West Virginia, and Delaware.
- Added a data-sources dialog with source attribution and non-endorsement information.

### Changed

- Updated current power, history, snapshot, and overview APIs to use ZIP data; county data remains available as an optional secondary view.
- Updated statewide power KPIs, incident summaries, charts, map labels, filters, and playback to use ZIP-based data and terminology.
- Kept county snapshots as the authoritative live statewide total where ZIP allocations can overlap, and limited live ZIP queries to the most recent five-minute snapshot window.
- Simplified large ZIP polygons before sending them to the browser to reduce GeoJSON payload and rendering cost.
- Added a compatibility fallback for partially synchronized deployments that do not yet contain the new application bootstrap.
- Updated dashboard labels, cache-busting references, README, architecture documentation, and version metadata for 5.0.0.
- Corrected the default deployment directory from `dashbord` to `dashboard`.
- Removed the SonarCloud validation job and its related CI variables.

### Fixed

- Prevented cancelled, cleared, expired, test, exercise, draft, and system weather alerts from appearing as active operational alerts; recent cancellation records now suppress their older alert revisions.
- Retained county boundaries in the ZIP view and corrected county-layer rendering and summary fallback behavior.


## 4.5.0
- Added OpenStreetMap Streets as the default detailed roadway basemap.
- Added Esri Satellite, OpenTopoMap, and No Basemap options.
- Increased maximum map zoom from 13 to 19 for street-level operational viewing.
- Added dedicated Leaflet panes so basemaps, county boundaries, and road-closure markers maintain correct visual order.
- Added map scale, live coordinate/zoom readout, and fullscreen map control.
- Added a Show on street map action to road-closure cards that zooms to level 17 and opens the corresponding marker popup.
- Preserved the selected basemap in local dashboard preferences.

# 4.4.0

- Added active Maryland road closures from `md_road_closures_current`.
- Added a Road Closures KPI with incident count and latest poll time.
- Added a selectable road-closure map layer and legend.
- Added a Roads intelligence tab with search and category filtering.
- Displays road name, jurisdiction, ZIP code, cross streets, direction, lanes, closure period, source details, flags, and UTC-to-Eastern timestamps.
- Categorizes closures as Incident, Weather, Construction, Event, or Other.

# 4.3.3

- Made the Statewide Customers Out KPI clickable.
- Added a statewide outage-history modal with selectable ranges from 24 hours through all available data.
- Added historical customers-out and outage-percentage series on one graph.
- Added current, peak, average, maximum rate, and customers-served summary metrics.
- Expanded the outage-history API to support 180-day, one-year, and three-year ranges.

## 4.3.2
- Made the Regular Gas KPI clickable.
- Added a Maryland gas-price history modal.
- Added selectable 30-day, 90-day, 6-month, 1-year, 3-year, and all-data ranges.
- Graphed Regular, Mid-grade, Premium, and Diesel prices together.
- Updated the gas API to return historical records for the selected range.

# 4.3.1

- Corrected Maryland river timestamps by treating NWPS/MariaDB values as UTC before displaying them in America/New_York.
- Added automatic EDT/EST labels based on daylight-saving time.
- Added river trend indicators, WFO, waterbody name, forecast crest, and expanded observation/forecast timestamps.
- Added expandable recent observation and forecast history for each gauge.

# 4.3.0

- Added Maryland NWPS river gauges API, map layer, KPI, status filtering, and river intelligence tab.
- Displays current stage, flow, forecast stage, flood category, thresholds, observation time, and latest poll time.

## 4.2.3 — Aviation time correction

### Fixed
- Made normalized FAA UTC database timestamps authoritative instead of raw period labels that may incorrectly contain EDT/EST.
- Displayed FAA advisory periods in UTC/Zulu first, with the corresponding Eastern time shown second.
- Displayed METAR observation timestamps in UTC/Zulu first, with Eastern time as a secondary reference.
- Preserved daylight-saving-aware EST/EDT conversion through the America/New_York time zone.
- Prevented raw FAA period strings labeled EDT or EST from overriding normalized UTC values.

## 4.2.2 — Mobile interface redesign

- Added persistent mobile navigation for Map, Operations, and Intelligence.
- Replaced desktop-style sliding sidebars with full-screen mobile workspaces.
- Increased touch targets and form-control sizes.
- Simplified the mobile command bar and map title.
- Improved KPI, layer, table, modal, and timeline layouts for narrow screens.
- Preserved the desktop and tablet layouts.

## 4.2.1.1 - 2026-07-22

- Added an optional ZIP-code outage map layer using `md_power_outages_zipcode_current` joined to `md_zip_code_shapes`.
- Added `api/outages_zip.php`, which returns current ZIP outage polygons as GeoJSON.
- Aligned the GUI with the latest FAA current-status and advisory-history tables from the updated NiFi flow.
- Kept expired FAA records out of Current while retaining them in History through `observed_active` and current-status `active` fields.
- Corrected the county table header to include the Customers column rendered by the GUI.
- Updated all visible release and cache-busting references to version **4.2.1.1**.

## 4.2.0 - 2026-07-21

- Added complete FAA operational advisory fields for ground stops and related programs.
- Added ground-stop period, departure facilities, previous/new delay totals, extension probability, impacting condition, operational comments, and raw advisory display.
- FAA operational start/end times now display in UTC/Zulu; local receipt/observation timestamps remain Eastern.
- Added database migration and a NiFi Groovy parser with deployment instructions.
- Expanded FAA search, cards, detail modal, and mobile presentation.

## 4.2.0 - 2026-07-20

- Fixed the selected-county summary card so the county name, customers out, outage rate, and customers served no longer run together.
- Added responsive spacing, labels, and a structured metric grid for county details.
- Updated browser cache-busting and visible release labels to **4.2.0**.

## 4.1.1 - 2026-07-20

- Fixed Aviation-tab airport headings that concatenated ICAO codes and database names, such as `KDCARONALD REAGAN WASHINGTON NTL`.
- Friendly names now take precedence for BWI, DCA, IAD, and other mapped airports.
- Aviation cards now display the three-letter airport identifier on its own line with a readable full airport name.
- Added a refreshed aviation card layout with flight-category and FAA status badges, observation age, temperature, dew point, calculated relative humidity, wind and gusts, visibility, altimeter, elevation, and airport location.
- Added collapsible raw METAR output and conditional raw TAF output when a TAF value is supplied by the API.
- Added an explicit `No FAA advisory` state when an airport has no current advisory.
- Improved aviation-card spacing, text wrapping, and mobile responsiveness.
- Updated the dashboard release and browser cache-busting version to **4.1.1**.

## 4.1.0 - 2026-07-20

- Split FAA advisories into dedicated **Current** and **History** areas.
- Current advisories now come directly from `faa_airport_current_status` where `active = 1`.
- Historical advisories now come from `faa_airport_advisories`, including active observations and cleared snapshots.
- Added 7-day, 30-day, 90-day, and one-year FAA history ranges.
- Added current/history status labels, recorded timestamps, raw FAA time fallbacks, and area details in the advisory modal.
- FAA map markers and METAR badges continue to represent current advisories only.
- Updated the dashboard release and browser cache-busting version to **4.1.0**.

## 4.0.7 - 2026-07-18

- Fixed county map popups showing `Current snapshot · —`.
- Added `dt_stamp` to the live outage API county records.
- Added a JavaScript fallback to the dashboard snapshot timestamp when a county row does not contain its own timestamp.
- Updated visible version labels and cache-busting references to **4.0.7**.

## 4.0.6 - 2026-07-18

- FAA advisory cards now hide the entire delay section when both average and maximum delay values are absent.
- FAA advisory details now omit the delay-information row when the FAA source does not publish delay estimates, such as a ground stop that only includes a reason and expected end time.
- Preserved partial-delay behavior: when only one delay value is supplied, the available value is shown and the other is labeled `Not reported`.
- Updated visible version labels and browser cache-busting references to **4.0.7**.

## 4.0.5

- Fixed FAA thunderstorm advisories showing `Average: Not reported · Maximum: Not reported` when delay values existed in a companion database row.
- FAA rows are now consolidated by airport, reason, and effective period before a display title is assigned.
- Preserves average and maximum delay values from the matching companion record.


## 4.0.5 - 2026-07-18

### Fixed
- Updated the browser title and visible dashboard header from **4.0.3** to **4.0.5**.
- Added version query strings to dashboard CSS and JavaScript assets to reduce stale browser-cache issues after deployment.
- Synchronized the `VERSION` file and README with release **4.0.5**.
- FAA API now reads a 15-minute polling snapshot window instead of requiring every advisory row to have the exact same `received_at` timestamp.
- Average and maximum delay values are retained when NiFi inserts related FAA records a few seconds or minutes apart.
- Duplicate advisories from repeated inserts are consolidated.
- Blank FAA event types with delay data are labeled **Delay Advisory**.
- FAA cards and the details modal now explicitly display **Not reported** when the FAA source does not provide a delay value.

## 4.0.3 - 2026-07-18

### Added
- Replaced the FAA count-only presentation with readable advisory cards.
- Added airport, event type, reason, average delay, maximum delay, status, severity, and live countdown details.
- Added FAA airport, status, and keyword filters.
- Added a keyboard-accessible advisory details modal.
- Added “Zoom to airport” actions from advisory cards and the details modal.
- Expanded FAA map-marker popups to list individual advisories.
- Added responsive FAA layouts for desktop, tablet, and mobile use.

### Changed
- Updated the dashboard and package version from 4.0.2 to 4.0.3.
- Added an operational note reminding users to confirm decisions through official FAA channels.

## 4.0.2 - 2026-07-17

- Moved the Leaflet zoom control away from the left Operations panel.
- Positioned map zoom controls in the upper-right usable map area.
- Added responsive offsets for tablet and mobile layouts.

## 4.0.1 - 2026-07-17

### Fixed
- Removed the restrictive Maryland-only basemap tile bounds that caused large gray areas on wide displays.
- Retained Maryland auto-fit while allowing surrounding Mid-Atlantic basemap tiles to render.
- Reduced the minimum zoom to 6 for better responsive map coverage.

All notable changes to the Chesapeake Operations Dashboard are documented here.

## 4.0.0 - 2026-07-18

### Added
- Full-screen Maryland-centered operational map.
- Floating collapsible operations and intelligence panels.
- Layer manager for outages, airports, FAA advisories and air quality.
- Animated outage timeline and historical county snapshot playback.
- Correlated incident summaries and operational-impact classification.
- Rich county, airport, FAA and AQI map popups.
- Dynamic map legends that track enabled layers and outage metric.
- Responsive light and dark themes.
- Dynamic METAR airport markers sourced from `airport_reference`.
- Visible VFR, MVFR, IFR, LIFR and unknown airport marker styles.
- GitLab CI/CD validation, backup, deployment and health verification.
- Production health endpoint at `api/health.php`.
- Rollback and server-preparation scripts.
- Deployment, configuration and troubleshooting documentation.

### Security
- Removed production database credentials from the distributable package.
- Added `config.example.php`; production `config.php` is excluded from Git.
- CI/CD uses file-type SSH key and known-host variables.

## 4.2.1.1
- Replaced the opaque operational score label with explicit live-data thresholds.
- Added visible contributing factors for Elevated, High, and Emergency operational states.
- Added a normal-state explanation when no monitored threshold is met.
- Added statewide outage percentage, county impact, weather severity, FAA advisory, and flight-category inputs.
