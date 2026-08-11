# Maryland EOC Dashboard 5.0.0

A PHP 8.4, MariaDB, Leaflet and Chart.js common operating picture for Maryland emergency operations.

Current release: **5.0.0**

## Included capabilities

- Full-screen Maryland map with ZIP-code outage choropleth.
- Floating and collapsible operational panels.
- METAR airport markers with flight-category status.
- FAA advisories and PurpleAir AQI overlays.
- Current and historical ZIP-code outage playback.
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
Path: /var/www/html/dashboard
Web stack: nginx -> Apache
```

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


## Version 5.0.0 power operations and map basemaps
Power operations now use the current and historical ZIP outage tables, joined to ZIP boundary geometry. The primary operational map opens with OpenStreetMap Streets and supports Esri Satellite, OpenTopoMap, or no basemap. Public tile services require internet access and their required attribution must remain visible.
