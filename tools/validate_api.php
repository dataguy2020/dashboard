#!/usr/bin/env php
<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$config = $root . '/config.php';
if (!is_file($config)) {
    fwrite(STDERR, "Missing config.php. Copy config.example.php and configure database credentials.\n");
    exit(2);
}
require $config;

$pdo = db();
$failures = [];
$checks = [];

function check_result(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $checks;
    $checks[] = [$name, $ok, $detail];
    if (!$ok) {
        $failures[] = $name;
    }
}

foreach (['md_zip_code_shapes', 'md_power_outages_zip_current', 'md_power_outages_zip_history'] as $table) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->execute([$table]);
    check_result('table ' . $table, (int)$stmt->fetchColumn() === 1);
}

$shapeCount = (int)$pdo->query("SELECT COUNT(*) FROM md_zip_code_shapes WHERE geometry_json IS NOT NULL AND TRIM(geometry_json) <> ''")->fetchColumn();
check_result('ZIP geometries loaded', $shapeCount > 0, (string)$shapeCount);

$currentCount = (int)$pdo->query('SELECT COUNT(*) FROM md_power_outages_zip_current')->fetchColumn();
check_result('current ZIP outage rows', $currentCount > 0, (string)$currentCount);

$historyCount = (int)$pdo->query('SELECT COUNT(*) FROM md_power_outages_zip_history')->fetchColumn();
check_result('historical ZIP outage rows', $historyCount > 0, (string)$historyCount);

$invalidPercent = (int)$pdo->query('SELECT COUNT(*) FROM md_power_outages_zip_current WHERE percent_out < 0 OR percent_out > 100')->fetchColumn();
check_result('current percentages valid', $invalidPercent === 0, (string)$invalidPercent . ' invalid');

$duplicateCurrent = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT zip_code, COUNT(*) c FROM md_power_outages_zip_current GROUP BY zip_code HAVING c > 1) d")->fetchColumn();
check_result('one current row per ZIP', $duplicateCurrent === 0, (string)$duplicateCurrent . ' duplicate ZIPs');

$sample = $pdo->query("SELECT geometry_json FROM md_zip_code_shapes WHERE geometry_json IS NOT NULL AND TRIM(geometry_json) <> '' LIMIT 25")->fetchAll(PDO::FETCH_COLUMN);
$invalidGeometry = 0;
foreach ($sample as $json) {
    $decoded = json_decode((string)$json, true);
    if (($decoded['type'] ?? null) === 'Feature') {
        $decoded = $decoded['geometry'] ?? null;
    }
    if (!is_array($decoded) || !in_array($decoded['type'] ?? '', ['Polygon', 'MultiPolygon'], true) || empty($decoded['coordinates'])) {
        $invalidGeometry++;
    }
}
check_result('sample geometries valid', $invalidGeometry === 0, (string)$invalidGeometry . ' invalid');

foreach ($checks as [$name, $ok, $detail]) {
    printf("[%s] %-36s %s\n", $ok ? 'PASS' : 'FAIL', $name, $detail);
}

if ($failures) {
    fwrite(STDERR, "\nValidation failed: " . implode(', ', $failures) . "\n");
    exit(1);
}

echo "\nPhase 2 database/API prerequisites passed.\n";
