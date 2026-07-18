# Architecture

## Browser

`index.php` loads the Leaflet and Chart.js interface. `assets/dashboard.js` calls the JSON endpoints under `api/` and renders map overlays, panels, charts, timeline playback and correlated summaries.

## Application API

Each endpoint loads the server-only `config.php`, queries MariaDB through PDO and returns the standard JSON envelope produced by `safe_endpoint()`.

## Data flow

External feeds are ingested by Apache NiFi into MariaDB. The dashboard reads the latest rows for current conditions and retained timestamped rows for charts and historical playback.

## Deployment

GitLab validates PHP and JavaScript, backs up the current production directory, uses `rsync` over SSH to deploy `main`, writes build metadata and verifies `api/health.php`.
