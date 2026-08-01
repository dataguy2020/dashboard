# EOC Dashboard 4.6.0.1 Phase 3

Phase 3 connects the dashboard user interface to the Phase 2 ZIP outage APIs.

## Included

- ZIP outage GeoJSON choropleth from `api/outages_zip_geojson.php`
- County/ZIP view switch
- ZIP outage KPI and analytics cards
- ZIP search with Enter-to-zoom behavior
- ZIP leader list and map selection
- ZIP outage history chart
- Polygon opacity control
- Mobile ZIP controls
- Graceful fallback when the optional search/statistics endpoints are unavailable

## Prerequisites

1. Complete Phase 1 migration and GeoJSON import.
2. Deploy Phase 2 API files.
3. Verify `api/outages_zip_geojson.php` returns a FeatureCollection.

## Validation

Open the dashboard, switch the outage selector to ZIP view, search for a five-digit ZIP, and verify the map zooms to the polygon and opens its popup.
