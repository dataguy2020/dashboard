# Maryland EOC Dashboard 3.0

A PHP 8.4 / MariaDB / Leaflet / Chart.js dashboard built for the supplied `dashboard` database.

## Version 3 highlights

- Consolidates all Version 2 fixes: Anne Arundel news schema, gas-series switching, current/future NWS alerts, current/upcoming FAA advisories, countdowns, advisory badges, METAR airport names/full-height panel, county change flashing, Eastern Time snapshot age, named source failures, draggable panels and persistent preferences.
- Maryland-constrained operational map with Home button and county double-click zoom.
- Unified map overlays for outage counties, METAR airports, FAA advisory badges and PurpleAir AQI sensors.
- Operations, Aviation, Weather and Executive dashboard layouts.
- Optional audible notification tone for new weather alerts/news.
- AJAX refresh, pause/resume, selectable intervals, global search, light/dark mode, JSON export and print/PDF.

## Database configuration

Edit `config.php` and set the MariaDB host, database, user and password.

## Data-source limitations

The supplied database does not include a Maryland road-closure table or weather-alert polygon geometry, and it does not include a configured radar-tile provider. Therefore the Roads and Radar layer controls are shown as disabled placeholders rather than fabricating data. Add those data sources before enabling them.

## Deployment

Extract under the web root, ensure PHP PDO MySQL is installed, and browse to `index.php`. The web browser needs outbound access for Leaflet/Chart.js CDNs, Carto tiles and the Maryland county GeoJSON.


## Alert timing fix

Weather alerts now use the NWS hazard `ends` time as the authoritative end of the event, with `expires` used only as a fallback. This prevents active advisories from disappearing when a CAP message revision expires before the underlying hazard ends.


## V3 weather-alert grouping update

The KPI and alert panel now use the same current/future alert dataset. CAP revisions for the same geographic segment are deduplicated, and matching segments are grouped into one expandable alert card with an affected-region count. The KPI reports the number of visible grouped cards and also shows the underlying active record and unique event-type counts.


## Outage history chart

Version 3 now includes an interactive Chart.js line graph backed by `md_power_outages_county`. It totals all county rows for a statewide series and can switch to any individual county. Operators can select 24 hours, 7 days, 30 days, 90 days, or all retained history. The API uses the newest database timestamp as the end of each range so the graph remains useful even when reviewing an older database snapshot.

## Polished V3 mockup-style interface

This release includes a visual redesign closely matching the approved dark EOC mockup: a Maryland-branded header, operational KPI cards, a three-column incident-command layout, integrated outage map/history placement, tighter alert and news cards, and responsive tablet/mobile layouts. All existing API endpoints, AJAX refresh logic, filters, map interactions, and database-driven content remain intact.

### Light-mode KPI visibility
Version 3 includes stronger light-theme borders, tinted card backgrounds, darker KPI values, and improved shadows so the summary cards remain visually distinct on a light page.

## Dynamic airport map markers

Airport markers are now generated from the latest row for every `aviation_metar.station_id` and the matching row in `airport_reference`. Newly added airports appear automatically after the next AJAX refresh when all of the following are true:

- `aviation_metar` contains a current observation for the station.
- `airport_reference.station_id` exactly matches the METAR ICAO identifier, such as `KBWI`.
- `airport_reference.latitude` and `airport_reference.longitude` contain valid decimal coordinates.
- The **Airports** map layer is enabled.

The map no longer depends on the built-in airport list. A small legacy coordinate list remains only as a backward-compatible fallback. Verify unmatched records with:

```sql
SELECT m.station_id
FROM (
    SELECT station_id, MAX(obs_time) AS obs_time
    FROM aviation_metar
    GROUP BY station_id
) m
LEFT JOIN airport_reference a
    ON UPPER(TRIM(a.station_id)) = UPPER(TRIM(m.station_id))
WHERE a.station_id IS NULL
   OR a.latitude IS NULL
   OR a.longitude IS NULL;
```

## RainViewer animated radar

The operational map now includes an optional animated RainViewer radar layer.

- Enable it with **Radar** in the map-layer bar.
- Controls include previous/next frame, play/pause, timeline, opacity and speed.
- Radar metadata is proxied through `api/radar.php` and refreshed every five minutes.
- The newest available frame is selected automatically when **Follow newest** is enabled.
- Personal-use RainViewer tiles have a native maximum zoom of 7. Leaflet upscales the layer above zoom 7 so radar remains visible while zooming into Maryland.
- The web server must allow outbound HTTPS access to `api.rainviewer.com` and the RainViewer tile host returned by that API.

RainViewer usage remains subject to its current API terms and attribution requirements.
