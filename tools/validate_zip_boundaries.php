#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}
require dirname(__DIR__) . '/config.php';

$pdo = db();
$summary = $pdo->query(<<<SQL
SELECT
    COUNT(*) AS total_rows,
    SUM(geometry_json IS NULL OR geometry_json = '') AS missing_geometry,
    SUM(JSON_VALID(geometry_json) = 0) AS invalid_json,
    SUM(population IS NULL) AS missing_population,
    SUM(housing_units IS NULL) AS missing_housing_units,
    SUM(center_latitude IS NULL OR center_longitude IS NULL) AS missing_centers,
    ROUND(SUM(OCTET_LENGTH(geometry_json)) / 1024 / 1024, 2) AS geometry_mb
FROM md_zip_code_shapes
SQL)->fetch();

printf("ZIP boundary validation\n");
printf("-----------------------\n");
foreach ($summary as $key => $value) {
    if (!is_int($key)) {
        printf("%-24s %s\n", str_replace('_', ' ', $key) . ':', (string)$value);
    }
}

$badZip = $pdo->query("SELECT zip_code FROM md_zip_code_shapes WHERE zip_code NOT REGEXP '^[0-9]{5}$'")->fetchAll(PDO::FETCH_COLUMN);
if ($badZip !== []) {
    echo "Invalid ZIP values: " . implode(', ', $badZip) . "\n";
}

$expected = 468;
$ok = (int)$summary['total_rows'] === $expected
    && (int)$summary['missing_geometry'] === 0
    && (int)$summary['invalid_json'] === 0
    && (int)$summary['missing_centers'] === 0
    && $badZip === [];

echo $ok ? "PASS: ZIP boundary data is ready.\n" : "FAIL: Review the counts above.\n";
exit($ok ? 0 : 2);
