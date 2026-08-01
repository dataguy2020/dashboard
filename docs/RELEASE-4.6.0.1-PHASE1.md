# Release 4.6.0.1 Phase 1

This stabilization release fixes the ZIP-boundary database and import layer.

## Fixed

- Removed unsupported `zip_name`, `arcgis_oid`, and `geom` assumptions.
- Matched the real `md_zip_code_shapes.geometry_json` schema.
- Added idempotent census metadata columns and indexes.
- Added a re-runnable transactional importer.
- Added polygon centroid calculation.
- Added validation, rollback, import metadata, and an optional GeoJSON optimizer.

## Not included in Phase 1

The ZIP map API and dashboard UI are part of later 4.6.0.1 phases. Existing 4.6.0 application files remain present for continuity.
