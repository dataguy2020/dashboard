# Maryland EOC Dashboard 4.6.0.1 — ZIP Boundary Phase 1

This release corrects the ZIP-boundary importer for the production table:

```text
md_zip_code_shapes
zip_code, geometry_json, source_name, source_updated_at, imported_at
```

It does **not** require `zip_name`, `arcgis_oid`, or a spatial `geom` column.

## 1. Back up the database

```bash
mysqldump -u YOUR_USER -p dashboard > dashboard-before-4.6.0.1.sql
```

## 2. Deploy the package

Preserve your production `config.php`. Replace application files only after making a backup.

```bash
cp -a /var/www/html/dashboard /var/www/html/dashboard-backup-4.6.0
unzip eoc-dashboard-4.6.0.1-phase1.zip -d /tmp
```

## 3. Run the migration

```bash
mysql -u YOUR_USER -p dashboard < database/4.6.0.1_migration.sql
```

The migration adds:

- `population`
- `housing_units`
- `land_area_sq_m`
- `water_area_sq_m`
- `center_latitude`
- `center_longitude`
- Import metadata and supporting indexes

## 4. Validate the GeoJSON without writing data

```bash
php tools/import_zip_boundaries.php data/Maryland_ZCTAs.geojson --dry-run
```

Expected:

```text
Inserted: 468
Updated: 0
Skipped: 0
```

In dry-run mode, “Inserted” means valid new features discovered; no database rows are changed.

## 5. Import the GeoJSON

```bash
php tools/import_zip_boundaries.php data/Maryland_ZCTAs.geojson
```

On the first run, expect approximately:

```text
Inserted: 468
Updated: 0
Skipped: 0
```

On later runs, expect the rows to be reported as updated. The importer is safe to rerun.

## 6. Validate the imported data

```bash
php tools/validate_zip_boundaries.php
```

Then run:

```bash
mysql -u YOUR_USER -p dashboard < database/validation.sql
```

Expected total: **468** ZIP boundaries.

## 7. Optional optimized GeoJSON

This removes unused Census attributes but does not alter polygon coordinates:

```bash
php tools/optimize_geojson.php \
  data/Maryland_ZCTAs.geojson \
  data/Maryland_ZCTAs.min.geojson
```

## Troubleshooting

### Unknown column `zip_name` or `arcgis_oid`

You are running the old 4.6.0 importer. Replace it with the 4.6.0.1 importer.

### `config.php` not found

Copy your production configuration into the dashboard root:

```bash
cp config.example.php config.php
```

Then update the database credentials.

### Some features are skipped

Review the generated file under:

```text
logs/zip-boundary-import-YYYYMMDD-HHMMSS.log
```

### Import consumes too much transaction space

Use a smaller batch size:

```bash
php tools/import_zip_boundaries.php data/Maryland_ZCTAs.geojson --batch-size=25
```
