# CODEX IMPLEMENTATION SPECIFICATION
## Chesapeake Operations Dashboard
**Version:** 1.0  
**Date:** August 13, 2026  
**Implementation target:** Existing dashboard application and supplied MariaDB/MySQL schema  
**Primary visual reference:** Supplied Chesapeake Operations Dashboard mockup  
**Primary database reference:** `schema-20260813-174841.sql`

---

# 1. Objective

Implement a new responsive **Chesapeake Operations Dashboard** based on the supplied visual mockup and the existing database schema.

The dashboard is an operational Maryland-focused interface for:

- Weather alerts
- Power outages
- Road closures
- Rivers and flood gauges
- Airport/METAR/FAA conditions
- Maryland gas prices
- Anne Arundel County news
- Historical operational data

The implementation MUST use actual schema-supported data. It MUST NOT invent metrics, database fields, APIs, records, or calculations simply because a visual element appears in the mockup.

The supplied mockup is a **visual/layout target**, not a data contract. The SQL schema is the authoritative data contract.

---

# 2. Critical Scope Exclusions

## 2.1 Exclude all Disney functionality

Do not query, expose, migrate, modify, depend on, or build UI around any table whose name begins with:

```text
disney_
```

The Disney application is outside the scope of this dashboard.

## 2.2 Exclude authentication and authorization

The new dashboard is not to depend on the existing Disney/dashboard authentication system.

Do not use the following tables for normal dashboard operation:

```text
dashboard_users
dashboard_roles
dashboard_user_roles
dashboard_permissions
dashboard_role_permissions
dashboard_user_theme_preferences
dashboard_audit_log
```

Do not add login, logout, registration, account approval, user administration, role administration, session-token UI, or permission-management pages as part of this implementation.

If existing application bootstrap code automatically initializes authentication, refactor the Chesapeake dashboard so that its public operational pages do not require that authentication path.

## 2.3 Other unrelated schema domains

Do not incorporate unrelated data merely because it exists in the database. In particular, federal roll-call data and other unrelated application tables are not part of the initial Chesapeake dashboard unless separately requested.

---

# 3. Schema-Supported Data Sources

The following tables are approved for this implementation.

## Weather

### `weather_alerts`

Relevant columns include:

```text
alert_id
EVENT
headline
description
severity
certainty
urgency
area_desc
effective
onset
expires
sent
STATUS
message_type
response
sender
sender_name
instruction
source_area
first_seen_at
last_seen_at
ends
created_at
```

Use this table for active alerts, alert lists, severity summaries, and alert details.

---

## Power outages

### `md_power_outages_county`

```text
AREA
dt_stamp
outages
customers
percent_out
ingest_time
```

Use for county-level current/latest outage metrics and county trend data where historical observations are retained in this table.

### `md_power_outages_zip_current`

```text
current_id
zip_code
source_uid
observed_at
outages
customers
percent_out
first_seen_at
last_seen_at
ingest_time
```

Use for current ZIP-level outage data.

### `md_power_outages_zip_history`

```text
id
zip_code
source_uid
observed_at
outages
customers
percent_out
polled_at
record_hash
```

Use for ZIP-level historical outage graphs and comparisons.

### `md_zip_code_shapes`

Use for ZIP boundary visualization where supported by the existing schema.

### `md_zip_boundary_metadata`

May be used for ZIP-boundary dataset metadata if useful.

---

## Road closures

### `md_road_closures_current`

Important fields include:

```text
rc_guid
road_name
closure_type
closure_summary
comments
jurisdiction
county_fips
zipcode
cross_street_1
cross_street_2
direction
lanes
type_summary
closure_start_utc
closure_end_utc
latitude
longitude
geom
construction_flag
debris_flag
fire_flag
water_flag
hazmat_flag
ice_flag
parade_flag
snow_flag
special_flag
trees_flag
accident_flag
weather_flag
wire_flag
other_flag
farmers_flag
block_flag
current_status
first_seen_at
last_seen_at
status_changed_at
removed_at
source_polled_at
ingested_at
```

Use this as the authoritative current road-closure source.

### `md_road_closures_history`

Use for road-closure history and event changes.

Relevant historical event values include:

```text
CREATED
UPDATED
REMOVED
EXPIRED
REACTIVATED
LEGACY_IMPORT
```

### `md_road_closure_poll_runs`

May be used for source/poll health and freshness diagnostics.

Do not display `md_road_closures_staging` as operational data.

---

## Rivers and water

### `md_nwps_gauges`

Important fields:

```text
gauge_id
gauge_name
station_name
waterbody_name
county_name
state_code
latitude
longitude
wfo
rfc
source_url
active
action_stage
minor_stage
moderate_stage
major_stage
record_stage
active_flag
source_updated_at
last_seen_at
updated_at
first_seen_at
```

### `md_nwps_stageflow_current`

Important fields:

```text
gauge_id
observed_at
stage_value
flow_value
forecast_at
observed_stage
observed_flow
forecast_stage
forecast_flow
flood_category
source_received_at
trend
source_polled_at
ingested_at
updated_at
```

### `md_nwps_stageflow_history`

Use for historical observed and forecast river data.

### `md_nwps_river_observations`

May be used where it provides additional valid river observations required by the existing application.

---

## Airports

### `airport_reference`

```text
station_id
faa_id
airport_name
city
state
county
latitude
longitude
elevation_ft
airport_type
facility_status
effective_date
last_updated
```

### `aviation_metar`

```text
station_id
obs_time
raw_observation
temp_c
dewpoint_c
wind_dir_degrees
wind_speed_kt
wind_gust_kt
visibility_statute_mi
altim_in_hg
flight_category
created_at
```

Use the latest observation per station for current METAR conditions.

### `faa_airport_current_status`

Use for active FAA airport events/delays.

Important fields include:

```text
airport_code
event_type
reason
avg_delay
max_delay
faa_start_time
faa_end_time
ground_stop_start_utc
ground_stop_end_utc
probability_extension
impacting_condition
faa_comments
active
first_seen_at
last_seen_at
cleared_at
```

### `faa_airport_advisories`

Use for FAA advisory history/details where needed.

---

## Gas prices

### `usa_state_gas_prices`

```text
price_date
state_name
state_code
regular
mid_grade
premium
diesel
SOURCE
loaded_at
```

Default dashboard gas-price display should filter to Maryland:

```text
state_code = 'MD'
```

Support Regular, Mid-Grade, Premium, and Diesel where the UI exposes fuel-type selection.

---

## News

### `aa_county_news`

```text
url_hash
article_url
title
published_date
department
article_text
article_html
list_date
source
first_seen
last_seen
```

Use for the Recent News panel and full news view.

External article URLs must be escaped/validated before output.

---

# 4. Core Engineering Rule: No Fabricated Data

Every visible metric MUST be traceable to:

1. an existing schema field;
2. a documented calculation using existing schema fields; or
3. an existing approved data source already used by the application.

Never hard-code the sample numbers shown in the mockup.

Do not create fake fallback values.

If a metric cannot be supported, show a useful empty/unavailable state or replace the visualization with a schema-supported metric.

Examples:

- Do NOT fabricate utility-company outage totals because the supplied outage tables do not contain a utility/company column.
- Do NOT hard-code the number of flooded gauges.
- Do NOT hard-code airport delay counts.
- Do NOT hard-code alert counts.

---

# 5. Overall Visual Design

Use the supplied dashboard image as the visual reference.

Target characteristics:

- Dark operations-dashboard theme
- Deep navy/charcoal background
- Slightly lighter card surfaces
- Rounded card borders
- Subtle borders/shadows
- High information density without clutter
- Strong typography hierarchy
- Compact status indicators
- Color used primarily to communicate status/severity
- Consistent card padding
- Responsive grid
- Desktop-first but fully usable on mobile

Do not copy sample values from the mockup.

---

# 6. Desktop Layout

## Header

Left:

```text
Chesapeake Operations Dashboard
Real-time monitoring of Maryland conditions and operations
```

Right:

- Current local time
- Manual Refresh button
- Auto Refresh status/control
- Time-range selector

Default time selector:

```text
Current
```

## Sidebar

```text
Overview

MONITORING
Weather & Alerts
Power Outages
Road Closures
Rivers & Water
Airports

DATA & TRENDS
Gas Prices
News
Historical Data

TOOLS
Reports
Maps
Settings
```

If Settings would require the excluded authentication/authorization subsystem, Settings may initially be limited to safe client-side/dashboard preferences or omitted until separately implemented.

---

# 7. Overview KPI Row

Create six responsive KPI cards.

## KPI 1 — Active Alerts

Source:

```text
weather_alerts
```

Count alerts that are currently effective and have not expired/ended.

Do not count clearly expired/cancelled alerts as active.

Show:

- active alert count
- optionally affected area/count information if reliably derivable
- freshness indicator

## KPI 2 — Power Outages

Primary source:

```text
md_power_outages_county
```

Show current/latest statewide customers out.

Important: avoid double counting. Determine the latest coherent county observation set before summing.

Also show total customers represented and/or percent out if useful.

## KPI 3 — Road Closures

Source:

```text
md_road_closures_current
```

Count records where:

```text
current_status = 'ACTIVE'
```

## KPI 4 — River Gauges

Sources:

```text
md_nwps_gauges
md_nwps_stageflow_current
```

Prefer a meaningful label such as:

```text
Gauges at/above flood stage
```

Derive dynamically.

Use `flood_category` when populated and reliable. Otherwise compare the current stage against the configured thresholds.

Recommended threshold classification:

```text
stage >= major_stage     => Major Flood
stage >= moderate_stage  => Moderate Flood
stage >= minor_stage     => Minor Flood
stage >= action_stage    => Action
otherwise                => Normal
```

Do not treat Action Stage as Flood Stage unless the label explicitly says "Action or Above."

## KPI 5 — Average Gas Price (MD)

Source:

```text
usa_state_gas_prices
```

Use the latest Maryland row and default to Regular.

Display:

- latest regular price
- date of price
- change from prior available observation where calculable

## KPI 6 — Airport Impacts

Source:

```text
faa_airport_current_status
```

Count distinct airport codes with an active event.

Do not call every event a "delay" unless the event data supports that terminology. A safer label is:

```text
Airports Impacted
```

or:

```text
Active FAA Impacts
```

---

# 8. Overview Main Panels

## 8.1 Current Alerts by Area

The mockup shows a Maryland map.

Implement the best schema-supported map available.

`weather_alerts.area_desc` is textual and may contain multiple forecast zones/counties. Do not pretend it is already a county foreign key.

If reliable parsing/mapping to Maryland counties already exists in the source application, use it.

Otherwise:

- show active alert polygons only if an approved geometry source exists;
- or use a county/area list grouped by `area_desc`;
- do not fabricate county geometry relationships.

The full Maryland outline should be displayed when geographic data supports it.

## 8.2 Power Outages Over Time

Use historical outage data.

Preferred data sources:

```text
md_power_outages_county
md_power_outages_zip_history
```

Do not sum ZIP totals and county totals together.

Default range when Overview is in Current mode may show a useful recent context window, such as 24 hours or 7 days, while the KPI itself remains current.

Clearly label the chart's historical window.

## 8.3 Power Outages by County

Source:

```text
md_power_outages_county
```

Use the latest coherent county snapshot.

Display a donut/bar visualization and provide a "View All Counties" action.

Use actual `AREA` values.

## 8.4 Active Road Closures

Source:

```text
md_road_closures_current
```

Display approximately 5 high-priority/recent active closures on Overview.

Suggested columns:

```text
Road
Type
Jurisdiction/ZIP
Status
Updated
```

Use closure flags and `closure_type`/`type_summary` rather than inventing categories.

## 8.5 River Gauges Above Flood Stage

Join:

```text
md_nwps_stageflow_current.gauge_id
    ->
md_nwps_gauges.gauge_id
```

Suggested columns:

```text
Gauge
Waterbody
County
Stage
Flood Category
Trend
Observed Time
```

Order the most significant flood categories first.

## 8.6 Average Gas Price Trend

Source:

```text
usa_state_gas_prices
```

Filter:

```text
state_code = 'MD'
```

Default:

```text
Regular
30 Days
```

Allow:

```text
Regular
Mid-Grade
Premium
Diesel
```

Historical range options should include only ranges supported by available data.

## 8.7 Airport Conditions

Join airport metadata to latest METAR and FAA current status.

Suggested display:

```text
Airport
Name
Weather summary
Flight Category
FAA Impact
Observation Time
```

Flight category status:

```text
VFR
MVFR
IFR
LIFR
```

Do not infer a numeric "delay minutes" value from arbitrary text unless it can be parsed safely and consistently.

FAA status details should remain accessible.

## 8.8 Outage Breakdown Panel

The mockup's "Customers Out by Utility" panel MUST NOT be implemented from the current schema because no utility field exists in the approved outage tables.

Replace it with one of:

```text
Customers Out by County
Top ZIP Codes by Customers Out
Outage Percentage by County
```

Preferred Overview replacement:

```text
Top ZIP Codes by Customers Out
```

Source:

```text
md_power_outages_zip_current
```

## 8.9 Recent News

Source:

```text
aa_county_news
```

Show newest items by `published_date` with sensible fallback to `first_seen` where necessary.

Display:

- title
- department/source when available
- published date
- safe external-link action

---

# 9. "Current" Selector

The upper-right selector MUST default to:

```text
Current
```

Recommended options:

```text
Current
Last 24 Hours
Last 7 Days
Last 30 Days
Last 90 Days
Custom Range
```

## Meaning of Current

"Current" means the latest known operational state of each source, not all records created today.

Examples:

- Weather: active, unexpired alerts
- County outages: latest coherent observation
- ZIP outages: `md_power_outages_zip_current`
- Road closures: active rows in `md_road_closures_current`
- Rivers: `md_nwps_stageflow_current`
- METAR: latest observation per airport
- FAA: active rows in `faa_airport_current_status`
- Gas prices: latest Maryland price row
- News: latest available news records

Historical selector choices should affect charts and lists only where meaningful historical data exists.

Do not force the same timestamp semantics onto every data source.

---

# 10. Weather & Alerts Page

Implement a dedicated page containing:

- Active alert KPI
- Severity distribution
- Active alerts list
- Alert details
- Effective/onset/expiration times
- Area description
- Instructions where supplied
- Alert map only where geometry mapping is legitimate
- Search/filter by event/severity/area
- Current vs recent historical view where available

Recommended severity ordering:

```text
Extreme
Severe
Moderate
Minor
Unknown
```

Never alter official alert wording in the detail view.

---

# 11. Power Outages Page

Provide:

- statewide current total
- total represented customers
- statewide percentage where mathematically appropriate
- county table
- county visualization
- ZIP outage map
- ZIP table
- historical trend
- top impacted ZIP codes
- top impacted counties
- timestamp/freshness

Do not sum county and ZIP datasets into one statewide total unless validating that they represent non-overlapping populations, which is not expected here.

Use one authoritative aggregation per metric.

---

# 12. Road Closures Page

Provide:

- current active count
- interactive map using latitude/longitude or geometry
- searchable/filterable closure list
- closure details
- type/category
- road
- cross streets
- direction
- lanes
- jurisdiction
- ZIP
- start/end
- first/last seen
- status
- source freshness

Filters may include the explicit schema flags:

```text
Construction
Debris
Fire
Water
Hazmat
Ice
Parade
Snow
Special Event
Trees
Accident
Weather
Wire
Other
Farmers Market
Block
```

Historical view should use `md_road_closures_history`.

---

# 13. Rivers & Water Page

Provide:

- active gauge count
- gauges in Action stage
- gauges in Minor Flood
- gauges in Moderate Flood
- gauges in Major Flood
- map of gauges
- current stage/flow
- flood thresholds
- trend
- observed time
- forecast where populated
- historical stage graph
- historical flow graph

Join gauge metadata to current/history data by `gauge_id`.

Use actual units supported by the source/application. Do not assume stage units or flow units if existing application metadata defines them differently.

---

# 14. Airports Page

Use:

```text
airport_reference
aviation_metar
faa_airport_current_status
faa_airport_advisories
```

Provide:

- airport map
- latest METAR
- raw METAR detail
- temperature
- dewpoint
- wind
- gust
- visibility
- altimeter
- flight category
- active FAA events
- advisory details

Use UTC/Zulu for aviation observation/advisory timestamps where appropriate.

Do not fabricate passenger flight delays from FAA traffic-management data.

---

# 15. Gas Prices Page

Use `usa_state_gas_prices`.

Default state:

```text
Maryland
```

Provide:

- latest Regular
- latest Mid-Grade
- latest Premium
- latest Diesel
- historical chart
- range selector

Suggested ranges:

```text
30 Days
60 Days
90 Days
6 Months
1 Year
3 Years
All Available
```

Only enable a range if data exists for it.

---

# 16. News Page

Use `aa_county_news`.

Provide:

- recent article list
- title
- published date
- department
- source
- search
- department filter
- safe link to original article
- optional internal detail view using stored article text

Do not render stored `article_html` without sanitization.

---

# 17. Historical Data Page

This page should unify historical analysis without merging incompatible datasets.

Provide data-domain tabs or sections:

```text
Power Outages
Road Closures
River Gauges
Gas Prices
FAA Advisories
```

Each domain should have its own valid date/time semantics.

Support CSV export only if an existing product requirement permits it. Do not expose raw bulk database dumps.

---

# 18. Maps Page

Create an operational map workspace using Leaflet if compatible with the existing application.

Suggested layers:

```text
Power Outages by ZIP
Road Closures
River Gauges
Airports
Weather Alerts (only where valid geometry is available)
```

Use OpenStreetMap or the application's existing approved basemap.

Requirements:

- Maryland-first extent
- layer toggles
- legends
- responsive popups
- marker clustering where necessary
- sensible zoom bounds
- no exposure of internal database identifiers unless useful

---

# 19. Reports Page

Initial implementation may provide on-screen summary reports derived from the approved data.

Do not create a large export subsystem unless the existing application already has one or it is separately requested.

Possible reports:

```text
Current Maryland Operational Summary
Current Power Outage Summary
Active Road Closure Summary
River Flood Status Summary
Airport Operational Summary
```

---

# 20. Refresh Behavior

Default:

```text
Auto Refresh: ON
Interval: 10 minutes
```

Provide:

- manual Refresh button
- auto-refresh on/off control
- visible last-updated state

Use AJAX/fetch/XHR so normal refreshes do not require full-page reload.

Prevent overlapping refresh requests.

If a request is still running when the next refresh interval occurs, do not start a duplicate request for the same resource.

A failed panel refresh should not blank successfully loaded data.

Show a non-intrusive stale/error state.

---

# 21. Data Freshness

Each major domain should expose its actual source timestamp.

Examples:

```text
Weather: last_seen_at / sent / effective
County outages: dt_stamp
ZIP outages: observed_at
Road closures: source_polled_at / last_seen_at
River gauges: observed_at / source_polled_at
METAR: obs_time
FAA: last_seen_at
Gas: price_date / loaded_at
News: published_date / first_seen
```

Do not represent the browser refresh time as the source observation time.

A global "Last Updated" may show the last successful UI refresh, but source-specific timestamps remain authoritative.

---

# 22. Time Zones

Default user-facing dashboard timezone:

```text
America/New_York
```

Aviation and operational source data that is conventionally expressed in UTC/Zulu should retain a clearly labeled UTC/Zulu representation where appropriate.

Do not modify stored database timestamps simply for display.

Perform timezone conversion in the application/API/presentation layer.

Use explicit timezone labels.

---

# 23. API / Backend Architecture

Prefer small read-only JSON endpoints for dashboard panels.

Suggested conceptual endpoints:

```text
/api/overview
/api/weather/alerts
/api/outages/current
/api/outages/history
/api/road-closures/current
/api/road-closures/history
/api/rivers/current
/api/rivers/history
/api/airports/current
/api/gas-prices
/api/news
```

Exact paths should follow the existing application's conventions.

Requirements:

- read-only for operational data
- prepared statements
- parameter validation
- bounded date ranges
- bounded result counts
- no arbitrary SQL
- no raw database error output
- consistent JSON envelope
- correct HTTP status codes
- cache headers appropriate to the refresh cadence
- server-side aggregation where practical

Example response concept:

```json
{
  "ok": true,
  "generated_at": "2026-08-13T20:00:00-04:00",
  "source_observed_at": "2026-08-13T19:50:00-04:00",
  "data": {}
}
```

Do not expose credentials, SQL strings, filesystem paths, stack traces, or internal secrets.

---

# 24. SQL and Aggregation Requirements

## Prepared statements

Use prepared statements for all user-controlled filters.

## Latest-row logic

"Latest" must be defined deliberately for each dataset.

Do not use an unqualified:

```sql
ORDER BY timestamp DESC LIMIT 1
```

for a multi-entity dataset when the requirement is latest per county, ZIP, airport, or gauge.

Use appropriate grouping/window/subquery logic supported by the deployed database version.

## Avoid double counting

Validate aggregation grain before summing.

Particularly:

- county outages vs ZIP outages
- multiple METAR observations
- FAA advisory history vs current status
- river observed vs forecast records

## Null handling

Do not convert unknown values into zero unless zero is semantically correct.

Display unknown values as:

```text
N/A
Unavailable
Not reported
```

as appropriate.

---

# 25. Frontend Charts

Use the charting library already present in the application where reasonable.

If none exists, Chart.js is acceptable.

Required behavior:

- responsive sizing
- tooltips
- accessible labels
- no fake interpolated values
- no chart failure when dataset is empty
- readable mobile rendering
- range labels
- unit labels
- source observation timestamps where useful

Do not use excessive animation in an operational dashboard.

---

# 26. Responsive Requirements

## Desktop

- persistent sidebar
- six KPI cards when width permits
- approximately three-column content grid
- maps and charts use available space
- dense tables remain readable

## Tablet

- collapse KPI cards to 2–3 columns
- sidebar may become collapsible
- content panels reflow without clipping

## Mobile

- single-column primary layout
- sidebar becomes drawer/hamburger navigation
- no horizontal page-level scrolling
- tables either scroll inside their card or transform to mobile cards
- charts remain legible
- maps use full card width
- minimum practical touch target approximately 44px
- filters/selectors remain usable
- all desktop functionality remains available unless inherently unsuitable

Test common viewport widths, including approximately:

```text
320
375
390
430
768
1024
1280
1440
1920
```

---

# 27. Accessibility

Target WCAG 2.1 AA where practical.

Requirements:

- keyboard navigation
- visible focus state
- semantic headings
- proper button elements
- form labels
- sufficient contrast
- status not communicated by color alone
- chart alternatives/summaries where practical
- meaningful link text
- ARIA only where native semantics are insufficient
- respect reduced-motion preferences

---

# 28. Security

Although the Chesapeake dashboard excludes authentication, it still requires normal web security.

Implement:

- output escaping
- input validation
- prepared SQL
- CSP compatibility
- safe external links
- `rel="noopener noreferrer"` where appropriate
- no secret exposure
- no debug stack traces in production
- no directory traversal
- no arbitrary file reads
- no SQL query parameters
- safe HTML sanitization if stored HTML is rendered
- reasonable API rate protection if exposed publicly

Do not weaken existing server security controls to make the dashboard work.

---

# 29. Loading, Empty, Error, and Stale States

Every asynchronous panel must support:

```text
Loading
Loaded
Empty
Error
Stale
```

Examples:

Loading:

```text
Loading current road closures…
```

Empty:

```text
No active road closures are currently reported.
```

Error:

```text
Road closure data is temporarily unavailable.
Last successful update: <timestamp>
```

Never replace an API failure with a fake zero.

A zero is valid only when the query successfully establishes that the count is zero.

---

# 30. Performance

Goals:

- avoid loading full historical tables on Overview
- aggregate server-side
- use bounded queries
- paginate long tables
- use database indexes already available
- recommend new indexes only when justified by query plans
- avoid N+1 database queries
- cache slowly changing reference data
- lazy-load non-visible heavy panels where useful
- debounce user filters
- do not repeatedly load identical map geometry

Codex should review query plans for expensive new queries before proposing schema changes.

---

# 31. Existing Application Preservation

Before changing code, Codex must inspect the supplied source tree and identify:

- application entry points
- configuration/bootstrap
- DB abstraction
- existing API conventions
- existing CSS framework
- JavaScript framework/libraries
- chart library
- map library
- routing
- environment configuration
- deployment assumptions

Prefer integrating into the current architecture over rewriting the entire application.

Do not delete working ingestion/database functionality.

Do not modify NiFi ingestion flows as part of this dashboard implementation unless a genuine data deficiency requires a separately approved ingestion change.

---

# 32. Configuration

Database credentials and secrets must remain outside source control using the application's existing configuration pattern.

If a sample config is required, create/update a safe example such as:

```text
config.example.php
.env.example
```

Do not place real credentials in generated files.

---

# 33. Current Selector Behavior by Domain

| Domain | Current behavior |
|---|---|
| Weather | Active/unexpired alerts |
| County outages | Latest coherent county observations |
| ZIP outages | `md_power_outages_zip_current` |
| Road closures | `current_status = 'ACTIVE'` |
| Rivers | `md_nwps_stageflow_current` |
| METAR | Latest `obs_time` per station |
| FAA | `faa_airport_current_status.active = 1` |
| Gas | Latest Maryland `price_date` |
| News | Latest available published records |

For historical selections, query the corresponding historical data only where it exists.

---

# 34. Suggested Overview Grid

Desktop visual hierarchy:

```text
┌────────────────────────────────────────────────────────────────────────────┐
│ Header                                  Refresh | Auto | Current ▼          │
├────────────────────────────────────────────────────────────────────────────┤
│ Alerts │ Outages │ Closures │ Rivers │ Gas │ Airports                     │
├─────────────────────────┬─────────────────────────┬────────────────────────┤
│ Current Alerts / Map    │ Outages Over Time       │ Outages by County      │
├─────────────────────────┼─────────────────────────┼────────────────────────┤
│ Active Road Closures    │ Flood-Stage Gauges      │ Gas Price Trend        │
├─────────────────────────┼─────────────────────────┼────────────────────────┤
│ Airport Conditions      │ Top ZIP Outages         │ Recent News            │
└─────────────────────────┴─────────────────────────┴────────────────────────┘
```

This is a conceptual layout. Match the supplied mockup's proportions and visual language.

---

# 35. Navigation and Deep Links

Each Overview card should link to the corresponding full page.

Examples:

```text
View All Alerts
View All Counties
View All Road Closures
View All River Gauges
View Gas Prices
View All Airports
View All News
```

Browser back/forward navigation should work normally.

Filters that materially define the page should be reflected in the URL query string where practical.

---

# 36. Testing Requirements

## Backend

Test:

- successful queries
- empty tables
- null fields
- malformed filters
- large date ranges
- unavailable DB
- stale source data
- duplicate observations
- latest-per-entity selection
- active/inactive filtering
- timezone conversion

## Frontend

Test:

- loading states
- error states
- empty states
- auto refresh
- manual refresh
- Current selector
- historical selector
- mobile navigation
- tables
- charts
- maps
- keyboard navigation
- links

## Data validation

For every Overview KPI, manually compare the displayed value with a direct SQL validation query.

Document those validation queries.

---

# 37. Acceptance Criteria

Implementation is complete only when all of the following are true:

1. The visual design substantially matches the supplied Chesapeake mockup.
2. The default upper-right selection is `Current`.
3. Disney tables are not used.
4. Authentication/authorization tables are not required for normal Chesapeake dashboard operation.
5. Every visible value is schema-supported.
6. No mockup sample numbers are hard-coded.
7. Current metrics update from the database.
8. Manual refresh works.
9. Auto refresh works without full-page reload.
10. Failed refreshes do not erase previously valid data.
11. Source freshness is visible.
12. Weather alerts work.
13. Power outage current and historical views work.
14. Road closure current and historical views work.
15. River current and historical views work.
16. Airport METAR and FAA status views work.
17. Maryland gas-price history works.
18. Anne Arundel County news works.
19. The unsupported "Customers Out by Utility" visualization is not fabricated.
20. Desktop layout is functional.
21. Tablet layout is functional.
22. Mobile layout is functional.
23. No horizontal page-level overflow exists at normal mobile widths.
24. Database queries use prepared statements where input is involved.
25. No secrets or stack traces are exposed.
26. Empty/error states are implemented.
27. Existing ingestion/database processes are not broken.
28. SQL validation queries are supplied for the major KPIs.
29. New files and changed files are documented.
30. A final implementation report identifies any mockup element that could not be supported by the schema.

---

# 38. Required Codex Workflow

Codex should perform the work in this order.

## Phase 1 — Audit

Inspect:

- source tree
- schema
- existing APIs
- DB access
- frontend libraries
- map implementation
- chart implementation
- responsive behavior

Produce a short implementation plan before making broad architectural changes.

## Phase 2 — Data mapping

Create a table mapping:

```text
UI component
database table(s)
database field(s)
calculation
current semantics
historical semantics
```

Flag unsupported mockup metrics.

## Phase 3 — Backend

Implement/readjust read-only data endpoints and aggregation queries.

Validate query output against SQL.

## Phase 4 — Overview

Implement the Overview screen first.

Do not proceed under the assumption that sample mockup numbers are correct.

## Phase 5 — Detail pages

Implement each domain page.

## Phase 6 — Responsive implementation

Validate desktop, tablet, and mobile.

## Phase 7 — QA

Run:

- syntax/lint checks
- relevant automated tests
- API tests
- responsive checks
- security review
- data validation

Fix failures rather than merely documenting them.

---

# 39. Deliverables from Codex

At completion, provide:

1. All modified/new application files.
2. Any required SQL migration file.
3. No destructive schema changes without explicit justification.
4. A `README` section explaining the Chesapeake dashboard.
5. A list of endpoints.
6. A list of tables used.
7. A list of tables explicitly excluded.
8. KPI validation SQL.
9. Test results.
10. Responsive-test results.
11. Security review notes.
12. Known limitations.
13. A list of any visual mockup elements changed because the schema could not support them.
14. Deployment instructions.
15. Rollback instructions.

---

# 40. Explicit Instructions to Codex

Treat the following as non-negotiable:

```text
DO NOT use Disney tables.

DO NOT implement or require the existing authentication/user/role system.

DO NOT fabricate data.

DO NOT hard-code the numbers shown in the mockup.

DO NOT assume a database field exists without verifying it in the supplied schema.

DO NOT create utility-level outage metrics because the supplied outage schema
does not contain a utility/company dimension.

DO NOT represent API/database failures as zero.

DO NOT confuse UI refresh time with source observation time.

DO NOT mix current and historical table semantics.

DO NOT double-count outage datasets.

DO NOT rewrite the entire application unless the existing architecture makes
incremental implementation genuinely impractical.

DO inspect the existing code before selecting libraries or architecture.

DO preserve existing working data ingestion.

DO use the supplied image as the visual target.

DO make Current the default dashboard mode.

DO make the dashboard fully responsive.

DO verify every major KPI directly against SQL before declaring completion.
```

---

# 41. Final Implementation Goal

The finished product should look and behave like the supplied Chesapeake Operations Dashboard mockup while remaining an accurate representation of the actual Maryland operational data available in the supplied database.

The visual design is aspirational.

The database schema is authoritative.

When the two conflict, preserve the visual concept but change the metric or component so that it truthfully represents data the system actually possesses.
