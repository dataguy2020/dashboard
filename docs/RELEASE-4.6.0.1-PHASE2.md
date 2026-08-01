# EOC Dashboard 4.6.0.1 — Phase 2

Phase 2 provides the backend API layer for ZIP outage intelligence.

## Included

- Schema-tolerant GeoJSON endpoint
- ZIP statistics endpoint
- ZIP history endpoint
- ZIP search endpoint
- ZIP leaderboard endpoint
- Idempotent database indexes
- CLI validation tool
- API documentation

## Compatibility

The shape APIs support both:

- the corrected Phase 1 `geometry_json` schema; and
- older installations that still contain optional `zip_name`, `population`, centroid, or spatial metadata columns.

No endpoint requires `zip_name`, `arcgis_oid`, or a spatial `geom` column.
