# Maryland EOC Dashboard 4.6.0.1 Phase 1

> ZIP-boundary database/import stabilization. Start with `docs/ZIP_BOUNDARY_PHASE1.md`.

# Maryland EOC Dashboard 4.2.1.1

A PHP 8.4, MariaDB, Leaflet and Chart.js common operating picture for Maryland emergency operations.

Current release: **4.2.1.1**

## Included capabilities

- Full-screen Maryland map with outage choropleth.
- Floating and collapsible operational panels.
- METAR airport markers with flight-category status.
- FAA advisories and PurpleAir AQI overlays.
- Current and historical county outage playback.
- Dynamic legends and rich map popups.
- Correlated power, weather, aviation and air-quality summaries.
- Responsive light and dark themes.
- GitLab CI/CD automatic production deployment.

## Requirements

- PHP 8.4 with PDO MySQL.
- MariaDB or MySQL containing the dashboard tables.
- Apache behind nginx, or another PHP-capable web server.
- Browser access to the Leaflet and Chart.js CDN resources used by the dashboard.

## Installation

```bash
cp config.example.php config.php
nano config.php
```

Set the database connection values in `config.php`, then ensure the web server can read the project files.

The production target documented for this repository is:

```text
Host: dashboard.dataguy2020.com
Path: /var/www/html/dashbord
Web stack: nginx -> Apache
```

The spelling `dashbord` is intentionally preserved because it is the supplied production path.

## Health check

```bash
curl -fsS https://dashboard.dataguy2020.com/api/health.php
```

## GitLab repository

```text
https://gitlab.com/mikes-development/eoc-dashboard
```

See `docs/DEPLOYMENT.md` for the CI/CD variables and server setup.


## Maryland NWPS River Gauges

Version 4.3.1 reads `md_nwps_gauges` and `md_nwps_stageflow_current` through `api/rivers.php`. The dashboard includes a river-gauge KPI, map layer, and Rivers intelligence tab.


## Statewide outage history

Click the **Customers Out** KPI to open statewide outage history. Choose 24 hours, 7 days, 30 days, 90 days, 6 months, 1 year, 3 years, or all available data. The graph shows customers without power and the statewide outage percentage.


## Version 4.6.0 map basemaps
The primary operational map now opens with OpenStreetMap Streets and supports Esri Satellite, OpenTopoMap, or no basemap. Public tile services require internet access and their required attribution must remain visible.


## 4.6.0 ZIP outage setup

See `docs/RELEASE-4.6.0.md`. Run the migration, then import `data/Maryland_ZCTAs.geojson` with the included CLI importer. The dashboard joins ZIP boundaries to live and historical ZIP outage tables.
