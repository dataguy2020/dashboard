# ParkPulse Disney Operations Dashboard 2.0

Responsive PHP/MariaDB dashboard for Walt Disney World operational and wait-time data.

## Major features

- Resort-wide executive summary, health score, and crowd indicator
- Park comparison and health cards
- Current attraction waits, status, estimated waits, return windows, and favorites
- Attraction detail modal with 24-hour history and 30-day statistics
- “What changed” feed for status transitions and material wait changes
- Hourly, daily, weekly, monthly, and yearly analytics
- Reliability rankings and downtime timeline
- Upcoming park schedules
- Browser-local favorites and notification permission support
- System-health page with feed freshness, record volume, and optional-table detection
- Mobile-first responsive behavior

## Requirements

- PHP 8.1+
- PDO MySQL extension
- MariaDB 10.2+ (window functions are used by the change feed)
- Existing Disney schema used by the NiFi flow

## Installation

1. Extract to the web root.
2. Preserve your existing `config.php`, or copy `config.example.php` to `config.php`.
3. Update database credentials.
4. Confirm the dashboard database user has `SELECT` access.
5. Open `index.php`.

```bash
cp config.example.php config.php
```

## Safe upgrade

The package does not include or overwrite `config.php`. Replace the application files while preserving your production configuration.

## Optional data

The System Health page detects optional forecast, weather, and transportation tables. Their absence does not break the dashboard. Those sections can be activated when the NiFi flow begins populating matching data sources.

## Version 2.0.0

This release expands the original Overview, Attractions, Trends, Reliability, and Schedules interface into a broader operations dashboard with detail views, change tracking, favorites, health scoring, mobile improvements, and collection monitoring.
