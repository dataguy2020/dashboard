# Troubleshooting

## Airport markers are absent

Confirm `api/metar.php` returns numeric `latitude` and `longitude` values and that the Airports layer is enabled.

```bash
curl -fsS https://dashboard.dataguy2020.com/api/metar.php
```

Check unmatched stations:

```sql
SELECT m.station_id
FROM (
    SELECT station_id, MAX(obs_time) AS obs_time
    FROM aviation_metar
    GROUP BY station_id
) m
LEFT JOIN airport_reference a
  ON UPPER(TRIM(a.station_id)) = UPPER(TRIM(m.station_id))
WHERE a.station_id IS NULL
   OR a.latitude IS NULL
   OR a.longitude IS NULL;
```

## Pipeline cannot write to the deployment path

```bash
sudo chown -R michael:www-data /var/www/html/dashbord
sudo find /var/www/html/dashbord -type d -exec chmod 755 {} \;
sudo find /var/www/html/dashbord -type f -exec chmod 644 {} \;
```

## Health check fails

```bash
curl -i https://dashboard.dataguy2020.com/api/health.php
sudo tail -n 100 /var/log/apache2/error.log
sudo tail -n 100 /var/log/nginx/error.log
```
