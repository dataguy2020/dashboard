# MRMS radar implementation staging area

This directory contains the files needed to prepare the Mid-Atlantic radar
archive before it is connected to production NiFi or the dashboard.

## Files

| File | Purpose |
| --- | --- |
| `NWSMRMS.md` | Full architecture, NiFi build, dashboard, retention, and operations guide. |
| `01_radar_schema.sql` | MariaDB tables and indexes for radar-frame metadata and ingest runs. |
| `MRMS_SOURCE_VERIFICATION.md` | Required confirmation of the exact NOAA product, URL, and sample before automation. |
| `radar-archive-parameters.example.properties` | Non-secret values to copy into the NiFi `Radar Archive` Parameter Context. |

## Safe implementation order

1. Complete `MRMS_SOURCE_VERIFICATION.md`; do not activate a guessed source URL.
2. Have the database administrator review and run `01_radar_schema.sql` against
   the `dashboard` database.
3. Create the archive directories and a restricted GDAL raster worker.
4. Create and test the three NiFi groups described in `NWSMRMS.md` with
   `radar.enabled=false`.
5. Enable the intake group and collect at least 24 hours of valid frames.
6. Add dashboard playback only after the archive has passed the operational
   checks.

No NiFi flow has been imported, no scheduled processor has been enabled, and
no dashboard behavior changes merely because these staging files exist.
