# Maryland EOC Dashboard 4.6.0

## ZIP Outage Intelligence

This release adds Maryland ZIP Code Tabulation Area polygons joined to `md_power_outages_zip_current` and `md_power_outages_zip_history`.

## Installation

1. Back up the database and dashboard.
2. Run `database/4.6.0_zip_boundaries.sql`.
3. Copy `config.example.php` to `config.php` if not already configured.
4. Import the supplied GeoJSON:
   `php tools/import_zip_boundaries.php data/Maryland_ZCTAs.geojson`
5. Verify 468 boundary features.
6. Deploy the dashboard files and hard-refresh the browser.

## Validation SQL

```sql
SELECT COUNT(*) FROM md_zip_code_shapes;
SELECT COUNT(*) FROM md_zip_code_shapes WHERE geometry_json IS NOT NULL;
SELECT COUNT(*) FROM md_power_outages_zip_current WHERE zip_code <> '';
SELECT z.zip_code, z.population, c.outages, c.customers, c.percent_out
FROM md_zip_code_shapes z LEFT JOIN md_power_outages_zip_current c ON c.zip_code=z.zip_code
ORDER BY c.outages DESC LIMIT 25;
```

The expected boundary count is 468. ZCTAs are Census statistical areas and may not exist for every USPS-only or PO-box ZIP code.
