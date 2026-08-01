# ZIP Outage API — Version 4.6.0.1 Phase 2

All endpoints require the dashboard `config.php`. Successful responses follow the dashboard wrapper:

```json
{"ok":true,"data":{},"generated_at":"..."}
```

Database timestamps are UTC. The browser should display them in `America/New_York`.

## `api/outages_zip_geojson.php`

Returns a GeoJSON `FeatureCollection` joining `md_zip_code_shapes` with `md_power_outages_zip_current`.

Each feature includes ZIP code, census fields when available, current outage fields, estimated population affected, source metadata, and Polygon/MultiPolygon geometry.

The legacy endpoint `api/outages_zip.php` delegates to this endpoint.

## `api/zip_statistics.php`

Returns statewide ZIP outage totals, affected ZIP count, statewide percentage, estimated population affected, and leading ZIPs.

## `api/outages_zip_history.php`

Required query parameter:

- `zip=21061`

Range options:

- `range=24h`
- `range=7d`
- `range=30d`
- `range=90d`
- `range=1y`
- `range=all`
- `days=14` for a custom number of days

The response is downsampled to at most 1,000 points.

## `api/search_zip.php`

Examples:

```text
api/search_zip.php?q=210&limit=20
api/search_zip.php?q=21224
```

Searches by ZIP prefix and returns map centers when Phase 1 centroid columns are populated.

## `api/zip_leaderboard.php`

Parameters:

- `metric=outages`
- `metric=percent`
- `metric=customers`
- `metric=newest`
- `metric=oldest`
- `limit=10` (maximum 100)

## Deployment

1. Complete Phase 1 migration and boundary import.
2. Run `database/4.6.0.1_phase2_indexes.sql`.
3. Deploy the `api/` files.
4. Run `php tools/validate_api.php`.
5. Test each endpoint in the browser or with `curl`.
