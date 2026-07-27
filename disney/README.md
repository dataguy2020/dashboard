# Walt Disney World Wait-Time Dashboard

Responsive PHP dashboard for the NiFi v4.1 Walt Disney World flow and MariaDB schema.

## Included views

- Overview
- Current attraction waits and operating status
- Park summaries
- Hourly, daily, weekly, monthly, and yearly trend charts
- Reliability and downtime analysis
- Status-event history
- Upcoming park schedules

## Requirements

- PHP 8.1 or newer
- PDO MySQL extension
- MariaDB with the v4.1 schema installed
- Web server such as Apache or nginx with PHP-FPM
- NiFi v4.1 flow writing data to the same database

## Installation

1. Extract this folder into the web root.
2. Copy `config.example.php` to `config.php`.
3. Update the database host, database name, username, and password.
4. Ensure the web server can read the files.
5. Open `index.php` in a browser.

Example:

```bash
cp config.example.php config.php
nano config.php
```

## Apache example

```apache
<VirtualHost *:80>
    ServerName disney.example.com
    DocumentRoot /var/www/disney-dashboard

    <Directory /var/www/disney-dashboard>
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
    </Directory>
</VirtualHost>
```

## nginx example

```nginx
server {
    listen 80;
    server_name disney.example.com;
    root /var/www/disney-dashboard;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /config\.php$ {
        deny all;
    }
}
```

## Database user example

```sql
CREATE USER 'dashboard_user'@'localhost' IDENTIFIED BY 'strong-password';
GRANT SELECT ON dashboard.* TO 'dashboard_user'@'localhost';
FLUSH PRIVILEGES;
```

The dashboard only needs `SELECT` permission because NiFi performs all inserts and updates.

## Notes

- Chart.js is loaded from jsDelivr.
- Database timestamps are treated as UTC and displayed in the browser's local timezone.
- The aggregate tables must be populated by the NiFi aggregate branches before longer-period charts contain data.

## Version 1.0.1

Fixed trend queries so hourly tables use `open_samples`/`downtime_samples`, while daily, weekly, monthly, and yearly tables use `open_percentage`/`downtime_minutes`.
