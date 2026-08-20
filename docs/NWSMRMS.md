# NWS/NOAA MRMS Mid-Atlantic Radar Archive and Playback

## Purpose

This guide defines a durable radar archive for storm progress and historical
playback across **Maryland, Delaware, the District of Columbia, Virginia,
Pennsylvania, and West Virginia**. The primary product is a single
Mid-Atlantic mosaic. It is supplemented, only when useful, by an optional
Washington D.C. (`LWX`) radar-site product.

The public dashboard should continue to use the live NWS radar service for a
current overlay. The archive is a separate pipeline: it captures timestamped
radar data, renders a dashboard-ready image, records its metadata, and allows
the dashboard to replay those saved frames. Do not scrape screenshots from
`radar.weather.gov` and do not store image bytes in MariaDB.

The NWS lists its official radar WMS/WFS services through its Cloud GIS page.
Those services are appropriate for a **live** map overlay. Historical playback
needs independently retained, timestamped products; NOAA MRMS is the preferred
source for that archive. See [NWS Cloud GIS Web Services](https://www.weather.gov/gis/cloudgiswebservices)
and [NWS Radar](https://radar.weather.gov/).

## Why use one Mid-Atlantic mosaic

The six-state dashboard spans multiple WSR-88D radars. A mosaic produces one
geographically consistent frame at one timestamp, with the best available
coverage blended together. A single series is simpler to retain, query, and
animate than switching among LWX, DOX, AKQ, PBZ, BGM, and other sites as a
storm crosses radar boundaries.

Use the optional LWX series for close inspection around the Baltimore-
Washington region during a selected event. It is a second, site-specific view;
it does not replace the regional mosaic.

## Architecture

```text
NOAA MRMS archive/current product
             |
             v
NiFi: discover -> download -> validate -> render-request -> store
             |                                      |
             v                                      v
      MariaDB radar_frames                 Raster worker (GDAL)
             ^                                      |
             |                                      v
Dashboard API <--- public radar PNG/WebP + world/bounds metadata
```

NiFi moves and validates files. A small raster worker performs GRIB2/GeoTIFF
conversion, clipping, colorization, and PNG/WebP generation. This division is
intentional: NiFi is not a GIS raster renderer and should not be asked to turn
large GRIB2 files into map images with Groovy scripts.

## Coverage and products

### Primary series: `mrms_midatlantic`

- Area: `PA, MD, DE, DC, VA, WV`, clipped to one fixed bounding box.
- Cadence: inspect for a new source frame every **5 minutes**.
- Product: a NOAA MRMS reflectivity mosaic product selected and documented at
  deployment time.
- Dashboard asset: transparent PNG or WebP in EPSG:4326.
- Recommended initial bounds: west `-84.0`, south `36.0`, east `-74.0`, north
  `42.5`. Adjust only once after confirming the desired map extent.
- Display label: `NEXRAD/MRMS composite reflectivity — observation <UTC time>`.

### Optional series: `nexrad_lwx`

- Area: LWX site coverage, clipped to the same dashboard extent or a smaller
  D.C./Baltimore detail extent.
- Cadence: normally disabled. Enable at 5 minutes only for an active event or
  retain a lower-frequency series if storage permits.
- Use: local detail and comparison; it is not the authoritative regional
  coverage layer.

### Source-admission rule (required)

Before enabling the flow, record the chosen NOAA product's exact URL template,
file extension, time convention, projection, and licensing/attribution in a
NiFi Parameter Context. Do not guess an MRMS object path from examples found
online. NOAA source layouts and product names can change.

The intake must accept a frame only when all of the following are true:

1. HTTP response is `200`.
2. Content type and file signature match the expected product.
3. File size is within a sensible range configured for that product.
4. The valid/observation time can be determined from the file metadata or its
   documented source name.
5. The observation time is not older than the configured maximum lag (initially
   20 minutes for a 5-minute product), unless processing an explicit backfill.

This prevents error pages, partial downloads, and stale images from appearing
as radar frames.

## Storage layout

Create a directory that the NiFi service account and raster worker can both
write/read. It must be outside the application source tree and served read-only
by the web server (or put in object storage). Example:

```text
/srv/dashboard-radar/
  incoming/mrms_midatlantic/2026/08/20/
  rendered/mrms_midatlantic/2026/08/20/
  incoming/nexrad_lwx/2026/08/20/
  rendered/nexrad_lwx/2026/08/20/
  failed/
```

Use deterministic UTC names:

```text
incoming/mrms_midatlantic/2026/08/20/mrms_midatlantic_20260820T014500Z.grib2.gz
rendered/mrms_midatlantic/2026/08/20/mrms_midatlantic_20260820T014500Z.webp
```

Never put raw frames or rendered image BLOBs in MariaDB. MariaDB stores the
index and integrity metadata; the file/object store holds the bytes.

## Database migration

Run the following as an administrator against the `dashboard` database. Review
the storage paths for your host first.

```sql
CREATE TABLE IF NOT EXISTS radar_frames (
  frame_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  series_code VARCHAR(48) NOT NULL,
  product_code VARCHAR(96) NOT NULL,
  observed_at DATETIME(3) NOT NULL,
  received_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  source_url VARCHAR(2048) NOT NULL,
  source_etag VARCHAR(255) NULL,
  source_last_modified VARCHAR(128) NULL,
  raw_path VARCHAR(1024) NULL,
  rendered_path VARCHAR(1024) NULL,
  rendered_format ENUM('png','webp') NULL,
  min_longitude DECIMAL(9,6) NOT NULL,
  min_latitude DECIMAL(8,6) NOT NULL,
  max_longitude DECIMAL(9,6) NOT NULL,
  max_latitude DECIMAL(8,6) NOT NULL,
  raw_bytes BIGINT UNSIGNED NULL,
  rendered_bytes BIGINT UNSIGNED NULL,
  sha256 CHAR(64) NULL,
  status ENUM('DISCOVERED','DOWNLOADED','RENDERED','FAILED','EXPIRED')
    NOT NULL DEFAULT 'DISCOVERED',
  failure_message VARCHAR(1024) NULL,
  PRIMARY KEY (frame_id),
  UNIQUE KEY uq_radar_frames_series_observed (series_code, observed_at),
  KEY idx_radar_frames_series_status_time (series_code, status, observed_at),
  KEY idx_radar_frames_observed (observed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS radar_ingest_runs (
  run_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  series_code VARCHAR(48) NOT NULL,
  started_at DATETIME(3) NOT NULL,
  completed_at DATETIME(3) NULL,
  status ENUM('STARTED','SUCCESS','PARTIAL','FAILED') NOT NULL,
  source_url VARCHAR(2048) NULL,
  observed_at DATETIME(3) NULL,
  frames_discovered INT UNSIGNED NOT NULL DEFAULT 0,
  frames_downloaded INT UNSIGNED NOT NULL DEFAULT 0,
  frames_rendered INT UNSIGNED NOT NULL DEFAULT 0,
  error_message VARCHAR(1024) NULL,
  PRIMARY KEY (run_id),
  KEY idx_radar_ingest_runs_series_started (series_code, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Verify after the first successful frame:

```sql
SELECT series_code, observed_at, status, rendered_path, raw_bytes, rendered_bytes
FROM radar_frames
ORDER BY observed_at DESC
LIMIT 20;

SELECT series_code, status, COUNT(*) AS frames,
       MIN(observed_at) AS oldest_frame,
       MAX(observed_at) AS newest_frame
FROM radar_frames
GROUP BY series_code, status;
```

## NiFi Parameter Context

Create a parameter context named `Radar Archive`. Do not put database passwords
in it; continue using the existing dashboard DBCP controller service.

Required parameters:

| Parameter | Initial value / purpose |
| --- | --- |
| `radar.enabled` | `false` until the source is verified |
| `radar.series.code` | `mrms_midatlantic` |
| `radar.product.code` | Exact chosen NOAA product name |
| `radar.source.url.template` | Verified source URL template only |
| `radar.poll.period` | `5 min` |
| `radar.max.source.lag` | `20 min` |
| `radar.incoming.root` | `/srv/dashboard-radar/incoming` |
| `radar.rendered.root` | `/srv/dashboard-radar/rendered` |
| `radar.min.longitude` | `-84.0` |
| `radar.min.latitude` | `36.0` |
| `radar.max.longitude` | `-74.0` |
| `radar.max.latitude` | `42.5` |
| `radar.retention.detail.days` | `14` |
| `radar.retention.hourly.days` | `90` |
| `radar.lwx.enabled` | `false` |
| `radar.lwx.source.url.template` | Verified LWX source URL, if enabled |

Use UTC for all source paths, attributes, database values, and dashboard labels.

## New NiFi process groups

Create the following **three new groups**. Do not attach them to the existing
weather-alert input/output ports: radar frames use the file store and
`radar_frames` table, not `weather_alerts`.

### 1. `Radar Archive - Mid-Atlantic Intake`

Run every five minutes with one concurrent task. Its responsibility is to
discover and download exactly one source frame, once.

```text
GenerateFlowFile - Radar Tick
  -> UpdateAttribute - Build Source Attributes
  -> InvokeHTTP - Fetch MRMS Frame
  -> RouteOnAttribute - HTTP and Size Validation
       valid -> UpdateAttribute - Frame Identity
             -> DetectMimeType
             -> ExecuteStreamCommand - Validate Raster Metadata
             -> RouteOnAttribute - Valid Time and Coverage
                  valid -> PutFile - Raw Radar Archive
                        -> PublishKafka/InvokeHTTP/PutFile - Render Request
                  invalid -> PutFile - Failed Radar Payload + LogMessage
       invalid -> LogMessage - Radar Fetch Failure
```

Processor details:

1. **GenerateFlowFile - Radar Tick**
   - Scheduling: `5 min`, timer driven, 1 task.
   - Custom attributes: `radar.series.code=${radar.series.code}` and
     `radar.run.started_at=${now():format("yyyy-MM-dd HH:mm:ss.SSS'Z'", "UTC")}`.
   - Keep its content empty.

2. **UpdateAttribute - Build Source Attributes**
   - Calculate a UTC candidate timestamp rounded to the product interval.
   - Set `radar.source.url` by substituting that timestamp into the verified
     `radar.source.url.template`.
   - Set deterministic `radar.raw.filename` and `radar.raw.relative.path`.
   - Set the bounds from the parameter context.
   - The exact timestamp pattern belongs here only after confirming the chosen
     product's naming convention.

3. **InvokeHTTP - Fetch MRMS Frame**
   - Method `GET`; remote URL `${radar.source.url}`.
   - Follow redirects only if NOAA documents them.
   - Connection/read timeout: `30 sec` / `90 sec` initially.
   - Set a descriptive `User-Agent` containing the dashboard name and an
     operational contact address.
   - Do not retry non-2xx responses immediately; a source frame can legitimately
     arrive late. Send 404/5xx to the next scheduled tick with a bounded retry.

4. **RouteOnAttribute - HTTP and Size Validation**
   - Allow only `invokehttp.status.code == 200`.
   - Reject HTML/XML content types and values below a product-specific minimum
     size. Add the final size thresholds after observing a week of normal data.

5. **DetectMimeType** and **ExecuteStreamCommand - Validate Raster Metadata**
   - The validation command calls a restricted wrapper around `gdalinfo -json`
     (or `wgrib2` when required by the product).
   - It returns a compact JSON result: observed time, projection, bounds,
     dimensions, product code, checksum, and a `valid=true|false` flag.
   - This wrapper must never accept a path supplied by a FlowFile attribute
     without validating that it is below `radar.incoming.root`.

6. **PutFile - Raw Radar Archive**
   - Directory: `${radar.incoming.root}/${radar.series.code}/...`.
   - Conflict resolution: `fail`; duplicate detection happens in the database.
   - Only the validated raw response reaches this processor.

7. **Render request**
   - Preferred: write a small JSON job file to an atomic queue directory such
     as `/srv/dashboard-radar/render-jobs/` with `PutFile`.
   - Alternative: invoke an internal, authenticated raster-worker API.
   - A job includes raw path, final rendered path, output bounds, series code,
     product code, observed UTC timestamp, and SHA-256. It does **not** include
     untrusted shell arguments.

Record the `DISCOVERED`/`DOWNLOADED` run and frame status with a `PutSQL` after
the source frame has passed validation. The upsert must use the unique key
`(series_code, observed_at)` so a retry cannot create duplicate frames.

### 2. `Radar Archive - Render Result Intake`

This group receives a render-success or render-failure job result from the
raster worker. It updates `radar_frames` and creates a row in `radar_ingest_runs`.

```text
GetFile - Render Results
  -> ValidateRecord / EvaluateJsonPath
  -> RouteOnAttribute - success
       success -> PutSQL - Mark Frame Rendered -> Archive Result JSON
       failure -> PutSQL - Mark Frame Failed   -> Archive Failure JSON + LogMessage
```

The rendered-success upsert should set:

```sql
UPDATE radar_frames
SET status='RENDERED', rendered_path=?, rendered_format=?, rendered_bytes=?,
    raw_path=?, raw_bytes=?, sha256=?, failure_message=NULL
WHERE series_code=? AND observed_at=?;
```

Keep result job files for at least 30 days for troubleshooting.

### 3. `Radar Archive - Retention`

Run once daily at a quiet UTC time. It expires database rows only after their
associated files were successfully deleted or moved to archival storage.

```text
GenerateFlowFile - Daily Retention Tick
  -> ExecuteSQLRecord - Find Expired Detail Frames
  -> SplitRecord
  -> ExecuteStreamCommand - Move/Delete Raw and Rendered Assets
  -> PutSQL - Mark Expired / Delete Index Row
  -> LogMessage - Retention Failure
```

Do not use NiFi `DeleteFile` with an unconstrained directory or a dynamic path
that has not been verified by a wrapper. The retention worker must reject any
path outside `/srv/dashboard-radar/`.

## Raster worker requirements

Deploy a small service or scheduled worker on the same trusted host/storage
network as NiFi. It needs GDAL with the driver required by the selected product
and read/write access only to the radar roots.

For each job it must:

1. Verify the input path is inside `incoming/` and the output is inside
   `rendered/`.
2. Validate the format and observation timestamp again.
3. Decompress/translate the source raster as needed.
4. Reproject to EPSG:4326.
5. Clip to the configured Mid-Atlantic bounds.
6. Apply a documented, fixed reflectivity color ramp and transparency for
   no-data values.
7. Write a PNG or WebP atomically: render to a temporary file, validate it,
   then rename it to the final path.
8. Return a result JSON with the paths, byte counts, SHA-256, bounds,
   observation time, and success/failure message.

Keep the original raw source and rendered asset linked by the same observation
timestamp. Do not derive a timestamp from the time the worker happened to run.

## Dashboard work (after ingestion is proven)

Add two read-only endpoints:

```text
GET /api/radar_frames.php?series=mrms_midatlantic&from=<UTC>&to=<UTC>
GET /api/radar_frames.php?series=mrms_midatlantic&at=<UTC>
```

They must return only `status='RENDERED'` rows and expose a public image URL,
not the server filesystem path. Example response item:

```json
{
  "series": "mrms_midatlantic",
  "observed_at": "2026-08-20T01:45:00Z",
  "image_url": "/radar/mrms_midatlantic/2026/08/20/mrms_midatlantic_20260820T014500Z.webp",
  "bounds": [[36.0, -84.0], [42.5, -74.0]],
  "product": "MRMS composite reflectivity"
}
```

In Leaflet:

1. Add a `Radar` overlay control, initially off.
2. Add a frame timestamp selector and play/pause button.
3. Load a frame using `L.imageOverlay(image_url, bounds, { opacity: 0.65 })`.
4. Prefetch at most one adjacent image; do not preload an entire storm.
5. Clearly show observation UTC time, source attribution, and a `No archived
   frame available` state.
6. Keep the live NWS WMS layer visually distinct from the archived series so a
   user cannot mistake current radar for a historical frame.

Do not begin dashboard integration until at least 24 hours of uninterrupted
archive frames have been validated.

## Retention and storage estimates

At 5-minute cadence there are 288 frames/day and 4,032 frames in 14 days. The
actual size depends on source resolution, clipping, and compression, so measure
it during a seven-day pilot before setting a quota. Estimate storage as:

```text
daily storage = average raw bytes + average rendered bytes × 288
```

Initial policy:

| Tier | Retention | Content |
| --- | --- | --- |
| Detail | 14 days | All 5-minute raw + rendered Mid-Atlantic frames |
| Hourly | 90 days | Keep one rendered frame per hour; raw optional |
| Event archive | Indefinite by policy | Frames explicitly attached to an event |
| LWX detail | 7 days by default | Enable only when needed; retain selected event frames |

Run a daily compaction job after the 14-day window to keep UTC hourly frames.
Never remove an asset associated with an open or retained operational event.

## Operational checks

### Every deployment

1. Confirm one new `RENDERED` `mrms_midatlantic` row appears within two source
   intervals.
2. Open its public URL directly; confirm it is an image, not an HTML error page.
3. Confirm the image bounds align with Maryland, Delaware, D.C., Virginia,
   Pennsylvania, and West Virginia.
4. Confirm the displayed observation time matches the source metadata.
5. Force a duplicate delivery in a test environment; confirm only one database
   row is retained for the series/timestamp.
6. Confirm failed source responses create a visible log/run error but do not
   overwrite a prior rendered frame.

### Daily health query

```sql
SELECT series_code,
       COUNT(*) AS rendered_last_24h,
       MIN(observed_at) AS first_frame,
       MAX(observed_at) AS newest_frame,
       TIMESTAMPDIFF(MINUTE, MAX(observed_at), UTC_TIMESTAMP()) AS newest_lag_minutes
FROM radar_frames
WHERE status = 'RENDERED'
  AND observed_at >= UTC_TIMESTAMP() - INTERVAL 24 HOUR
GROUP BY series_code;

SELECT series_code, status, COUNT(*) AS frames, MAX(observed_at) AS newest_observation
FROM radar_frames
WHERE observed_at >= UTC_TIMESTAMP() - INTERVAL 24 HOUR
GROUP BY series_code, status;
```

Alert when the primary series has no rendered frame for 20 minutes, or if the
newest source observation lags current UTC by more than 20 minutes.

## LWX activation procedure

Only activate LWX after the primary mosaic is working.

1. Verify the exact NOAA LWX product and source URL with the same admission
   rules as the mosaic.
2. Set `radar.lwx.enabled=true`; keep all LWX paths under the `nexrad_lwx`
   series code.
3. Clone the intake group, changing only source/product/series/bounds. Do not
   reuse the mosaic's filename or unique-series identity.
4. Start at 5-minute cadence for the event window.
5. Confirm it appears as a separately labeled `LWX Local Detail` dashboard
   layer.
6. Disable it after the event and let the shorter LWX retention policy apply.

## Rollback

To stop archive capture, disable only `GenerateFlowFile - Radar Tick`. This
preserves the existing stored assets and lets the render-result group finish
already submitted jobs. Do not delete the database rows or radar directories
until retention has verified the corresponding files.

## What must be supplied before building the NiFi export

To produce an importable NiFi 2.9 JSON flow safely, provide:

1. A verified NOAA MRMS product URL template and one successfully downloaded
   sample file.
2. The chosen raw product format and exact observation-time naming convention.
3. The approved archive root path or object-storage bucket/prefix.
4. Whether GDAL can be installed/run on the NiFi host, or the hostname and API
   contract of a separate raster worker.
5. The existing dashboard database process-group export/controller-service ID
   to reference the correct DBCP pool without copying credentials.
6. Confirmation of the final regional bounds and desired output format
   (`webp` recommended, `png` if lossless transparency is required).

Once those are supplied, the process groups above can be exported as a
versioned NiFi flow with concrete paths, commands, and controller-service
references.
