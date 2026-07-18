<?php
require __DIR__ . '/../config.php';
safe_endpoint(function (): array {
    $sql="SELECT p.* FROM purpleair_measurements p JOIN (SELECT sensor_index, MAX(inserted_at) t FROM purpleair_measurements GROUP BY sensor_index) x ON x.sensor_index=p.sensor_index AND x.t=p.inserted_at ORDER BY p.pm25_atm DESC LIMIT 100";
    return db()->query($sql)->fetchAll();
});
