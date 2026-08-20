# Event Capture

## Purpose

Event Capture preserves source-backed operational conditions during a named incident or operational period. It does not alter any source or ingestion table.

## Start an event

1. Open **Tools → Event Capture**.
2. Enter a concise event name and, optionally, notes such as an incident number, scope, or operational context.
3. Select **Start event and capture snapshot**.

The dashboard immediately creates an active event and captures its first snapshot.

## Capture during an event

- Select **Capture now** for an immediate manual snapshot.
- While the dashboard remains open, active events are captured after successful dashboard refreshes, no more often than once every 10 minutes.
- A failed dashboard refresh does not create a snapshot. Existing snapshots remain unchanged.

Automatic capture is server-side. Every active event is captured using its saved interval (15 or 30 minutes when created in the dashboard), including while no dashboard browser is open. Starting an event still captures an immediate `START` snapshot; **Capture now** remains available for an extra on-demand snapshot. While an event is active, use its **Interval** selector and **Save interval** button to change between 15 and 30 minutes.

Enable the scheduled capture job once on the server (the five-minute cron frequency lets the job enforce its 15-minute interval accurately):

```cron
*/5 * * * * /usr/bin/php /var/www/html/dashboard/tools/capture_active_events.php >> /var/www/html/dashboard/logs/event-capture.log 2>&1
```

The job uses a database advisory lock, so overlapping cron invocations cannot create duplicate captures. It only processes events whose status is `ACTIVE` and skips events captured within their saved interval.

## Comments and images

Select **View** for an event to add timestamped operational comments and attach up to five JPEG images to each comment. Each image must be 10 MB or smaller. Comments and images may be added to active or closed events; they remain associated with that event and are included whenever its PDF report is generated.

Images are stored as validated JPEG attachments in protected event media storage and are served through the dashboard’s event-media endpoint. They are not placed in a public upload directory.

## End an event

1. In the **Active event capture** section, select **Close event**.
2. The event becomes closed and no longer receives automatic or manual snapshots.

Closing does not delete snapshots.

## Data preserved per snapshot

Each snapshot is generated directly from the operational database at its capture time and stores:

- latest row per county from `md_power_outages_county`;
- current ZIP outages from `md_power_outages_zip_current`;
- active, unexpired weather alerts from `weather_alerts`;
- active road closures from `md_road_closures_current`;
- active Maryland river gauges and current stage/flow values from `md_nwps_gauges` and `md_nwps_stageflow_current`;
- latest METAR per airport from `aviation_metar` and `airport_reference`;
- active FAA airport impacts from `faa_airport_current_status`;
- latest Maryland gas-price record from `usa_state_gas_prices`; and
- valid, non-future Anne Arundel County news records from `aa_county_news`.

County outage totals are retained separately from ZIP outages. They are never combined into one statewide outage total.

## Reports and downloads

Select **View** for an event, then:

- choose a PDF template (**Executive**, **Operational**, **Public information**, or **After-action**) and then select **PDF report**; or
- choose **Download JSON** beside any snapshot for its complete raw, source-backed records.

PDF reports include the selected narrative, peak-impact trend/ranking graphics, event comments, embedded JPEG image attachments, and appendices for data sources/method, data availability/limitations, snapshot index, and operational timeline. The professional visual report also includes a dedicated NWS alert-boundary map for every alert issued between the event start and end. It draws only direct NWS alert geometry, stored resolved authoritative geometry, or locally cached authoritative NWS zone/UGC geometry; alerts with no authoritative geometry remain textual only. JSON is the complete event evidence export.

## Storage and security

Event metadata is stored in `operations_events`; snapshots are stored in `operations_event_snapshots`; comments are stored in `operations_event_comments`; and image metadata is stored in `operations_event_media`. No Disney tables or dashboard account/role tables are used.

The dashboard intentionally has no authentication. Restrict network access to trusted operational users because starting, closing, and capturing events write to the dashboard database.

## Retained historical example

The Event Capture history includes **Historical county outage impact review - August 10, 2026**. It is a closed, source-backed retrospective review built from 12 `md_power_outages_county` observations between 5:01 PM and 7:46 PM ET. Its PDF includes a county-outage trend chart and the peak observation (58,343 customers out at 6:01 PM ET). Historical-review snapshots are explicitly marked `HISTORICAL` and preserve county-outage records only; they do not imply that weather, road, river, aviation, gas, or news data was retrospectively available at those timestamps.

The PDF report includes an executive impact analysis, an outage trend chart, a ranked peak-county bar chart, start/peak/end comparisons, recovery change, percent of represented customers affected, source coverage, and a snapshot timeline.

## Peak-impact calculation

Peak impact is the maximum `customers_out` from the event snapshots’ county statewide summaries. If tied, the earliest captured snapshot is used. ZIP outages are matched to that county-peak timestamp (or, for retained history, the nearest ZIP-history observation) and displayed as local context only. ZIP totals are never added to the county statewide total.

## Priority 3 configuration migration

The remaining Event Capture and Reporting controls require the migration below before deploying the updated event API:

```bash
mysql -u dashboard -p dashboard < /var/www/html/dashboard/migrations/20260819_event_capture_priority3.sql
```

It adds optional event context (operational period, lead agency, geographic scope, tags, retention), persisted source selection for future snapshots, snapshot annotations, the event-closure checklist, comparison support, and archival metadata. Existing events retain their current all-source behavior until a source selection is saved.
