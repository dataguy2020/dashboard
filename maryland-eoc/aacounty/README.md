# Anne Arundel County EOC Dashboard 5.0.1

PHP 8.x / MariaDB dashboard using the existing `dashboard` database feeds.

## Supported feeds
- `md_power_outages_county`
- ZIP outage tables (`md_power_outages_zip`, `md_power_outages_zipcode`, or `power_outages_zip`)
- NWS alert tables (`weather_alerts`, `nws_alerts`, or `nws_weather_alerts`)
- `aviation_metar` + optional `aviation_airports`
- `faa_airport_current_status` or `faa_airport_advisories`
- `aa_county_news`
- AACPS status tables (`aacps_school_status`, `aa_county_public_schools_status`, or `aacps_status`)
- Optional road closure tables (`md_sha_road_closures`, `road_closures`, or `md_road_closures`)

The API detects optional tables and common column-name variants. Missing feeds display as **Not configured** rather than breaking the page.

## Install
```bash
sudo unzip aa-eoc-dashboard-5.0.0.zip -d /var/www/html/
cd /var/www/html/aa-eoc-dashboard-5.0.0
sudo cp config.example.php config.php
sudo nano config.php
sudo chown -R www-data:www-data /var/www/html/aa-eoc-dashboard-5.0.0
```

Create a read-only database user:
```sql
CREATE USER 'dashboard_reader'@'localhost' IDENTIFIED BY 'LONG_RANDOM_PASSWORD';
GRANT SELECT ON dashboard.* TO 'dashboard_reader'@'localhost';
FLUSH PRIVILEGES;
```

Open `/aa-eoc-dashboard-5.0.0/index.php`.

School status is labeled exclusively as **Anne Arundel County Public Schools (AACPS)**.

## Notes
- Leaflet, OpenStreetMap, and Chart.js load from public CDNs.
- The operational status is an automated indicator based on alerts, outages, road records, FAA advisories, and flight conditions. It is not an official EOC activation declaration.
- For production, restrict MariaDB access to SELECT only and serve over HTTPS.
