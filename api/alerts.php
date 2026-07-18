<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/alerts_data.php';

safe_endpoint(function (): array {
    return current_weather_alert_groups(db());
});
