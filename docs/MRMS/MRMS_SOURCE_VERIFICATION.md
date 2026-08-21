# MRMS source verification gate

Complete this checklist before building or enabling the NiFi intake flow. The
purpose is to prevent a production archive from using a guessed, changed, or
non-archivable source path.

## Required evidence

- [ ] Official NOAA/NWS source page or service documentation URL:
- [ ] Exact product name and product code:
- [ ] Exact URL template, including date/time substitutions:
- [ ] One successful sample URL and the downloaded sample file name:
- [ ] Sample HTTP status, content type, byte size, and SHA-256:
- [ ] Source observation/valid timestamp and how it is encoded:
- [ ] File format (`GRIB2`, `GeoTIFF`, etc.) and projection:
- [ ] Confirmed GDAL command that reads the sample successfully:
- [ ] Confirmed geographic coverage includes all of PA, MD, DE, DC, VA, and WV:
- [ ] Rate/usage guidance and required source attribution:
- [ ] Contact/owner who approved the source configuration:

## Acceptance test

For at least three consecutive expected intervals, verify:

1. A unique source frame becomes available.
2. Its observation time advances at the documented cadence.
3. The file has valid raster metadata and is not an HTTP error document.
4. The raster can be reprojected and clipped to the configured Mid-Atlantic
   extent.
5. The rendered output aligns geographically with known coastlines/state
   boundaries in the dashboard map.

Only then replace the `REPLACE_WITH_...` entries in
`radar-archive-parameters.example.properties`, create the NiFi Parameter
Context, and set `radar.enabled=true`.

## LWX detail gate

The optional LWX detail series has its own source verification. Do not copy the
MRMS URL or enable `radar.lwx.enabled` until an LWX product sample has passed
the same checks. It must use `nexrad_lwx` as a distinct series code so it cannot
overwrite Mid-Atlantic mosaic frames.
