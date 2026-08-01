# Phase 3 deployment

1. Back up the current dashboard directory.
2. Deploy this package over the Phase 2 installation while preserving production `config.php`.
3. Hard-refresh the browser or clear cached JavaScript/CSS.
4. Test these endpoints directly:
   - `/api/outages_zip_geojson.php`
   - `/api/zip_statistics.php`
   - `/api/search_zip.php?q=21061`
   - `/api/outages_zip_history.php?zip=21061&range=7d`
5. On the dashboard select **ZIP view** and verify polygons, analytics, search, opacity, and history.

No new Phase 3 database migration is required beyond Phase 1 and Phase 2.
