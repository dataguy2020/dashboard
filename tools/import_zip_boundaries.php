#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This importer must be run from the command line.\n");
    exit(1);
}

require dirname(__DIR__) . '/config.php';

$options = getopt('', ['file:', 'dry-run', 'batch-size:', 'source-url:', 'help']);
if (isset($options['help'])) {
    echo <<<TXT
Usage:
  php tools/import_zip_boundaries.php [GeoJSON file]
  php tools/import_zip_boundaries.php --file=/path/to/file.geojson [--dry-run] [--batch-size=100]

Options:
  --file         GeoJSON input path. Positional path is also accepted.
  --dry-run      Parse and validate without writing to MariaDB.
  --batch-size   Commit after this many features (default: 100).
  --source-url   Override source URL stored in import metadata.
  --help         Show this help.
TXT;
    exit(0);
}

$positionalFile = null;
foreach (array_slice($argv, 1) as $argument) {
    if (!str_starts_with($argument, '--')) {
        $positionalFile = $argument;
        break;
    }
}
$file = (string)($options['file'] ?? $positionalFile ?? dirname(__DIR__) . '/data/Maryland_ZCTAs.geojson');
$dryRun = array_key_exists('dry-run', $options) || in_array('--dry-run', $argv, true);
$batchSize = max(1, (int)($options['batch-size'] ?? 100));
$sourceUrl = (string)($options['source-url'] ?? 'https://hub.arcgis.com/api/v3/datasets/eb706b48117b43d482c63d02017fc3ff_1/downloads/data?format=geojson&spatialRefId=4326&where=1%3D1');

if (!is_file($file) || !is_readable($file)) {
    fwrite(STDERR, "GeoJSON file is not readable: {$file}\n");
    exit(1);
}

$started = microtime(true);
$raw = file_get_contents($file);
if ($raw === false) {
    fwrite(STDERR, "Unable to read GeoJSON file: {$file}\n");
    exit(1);
}

try {
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, "Invalid GeoJSON JSON: {$e->getMessage()}\n");
    exit(1);
}

if (($data['type'] ?? null) !== 'FeatureCollection' || !is_array($data['features'] ?? null)) {
    fwrite(STDERR, "Input must be a GeoJSON FeatureCollection.\n");
    exit(1);
}

/** @return array{0:float,1:float}|null longitude, latitude */
function polygonCentroid(array $rings): ?array
{
    $weightedX = 0.0;
    $weightedY = 0.0;
    $totalArea = 0.0;

    foreach ($rings as $ringIndex => $ring) {
        if (!is_array($ring) || count($ring) < 4) {
            continue;
        }
        $twiceArea = 0.0;
        $cx = 0.0;
        $cy = 0.0;
        $count = count($ring);
        for ($i = 0; $i < $count - 1; $i++) {
            $x1 = (float)$ring[$i][0];
            $y1 = (float)$ring[$i][1];
            $x2 = (float)$ring[$i + 1][0];
            $y2 = (float)$ring[$i + 1][1];
            $cross = ($x1 * $y2) - ($x2 * $y1);
            $twiceArea += $cross;
            $cx += ($x1 + $x2) * $cross;
            $cy += ($y1 + $y2) * $cross;
        }
        if (abs($twiceArea) < 1.0e-14) {
            continue;
        }
        $area = $twiceArea / 2.0;
        $ringCx = $cx / (3.0 * $twiceArea);
        $ringCy = $cy / (3.0 * $twiceArea);
        $weight = $ringIndex === 0 ? abs($area) : -abs($area);
        $weightedX += $ringCx * $weight;
        $weightedY += $ringCy * $weight;
        $totalArea += $weight;
    }

    if (abs($totalArea) < 1.0e-14) {
        return null;
    }
    return [$weightedX / $totalArea, $weightedY / $totalArea];
}

/** @return array{0:float,1:float}|null longitude, latitude */
function geometryCentroid(array $geometry): ?array
{
    $type = $geometry['type'] ?? '';
    $coordinates = $geometry['coordinates'] ?? null;
    if (!is_array($coordinates)) {
        return null;
    }

    $polygons = $type === 'Polygon' ? [$coordinates] : ($type === 'MultiPolygon' ? $coordinates : []);
    $sumX = 0.0;
    $sumY = 0.0;
    $count = 0;
    foreach ($polygons as $polygon) {
        $centroid = polygonCentroid($polygon);
        if ($centroid !== null) {
            $sumX += $centroid[0];
            $sumY += $centroid[1];
            $count++;
        }
    }
    return $count > 0 ? [$sumX / $count, $sumY / $count] : null;
}

$features = $data['features'];
printf("Reading %s\n", $file);
printf("Features found: %d\n", count($features));

$pdo = null;
$stmt = null;
$existsStmt = null;
$metadataStmt = null;
if (!$dryRun) {
    $pdo = db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->prepare(<<<SQL
INSERT INTO md_zip_code_shapes
(
    zip_code,
    geometry_json,
    population,
    housing_units,
    land_area_sq_m,
    water_area_sq_m,
    center_latitude,
    center_longitude,
    source_name,
    source_updated_at,
    imported_at
)
VALUES
(
    :zip_code,
    :geometry_json,
    :population,
    :housing_units,
    :land_area_sq_m,
    :water_area_sq_m,
    :center_latitude,
    :center_longitude,
    :source_name,
    UTC_TIMESTAMP(),
    UTC_TIMESTAMP()
)
ON DUPLICATE KEY UPDATE
    geometry_json = VALUES(geometry_json),
    population = VALUES(population),
    housing_units = VALUES(housing_units),
    land_area_sq_m = VALUES(land_area_sq_m),
    water_area_sq_m = VALUES(water_area_sq_m),
    center_latitude = VALUES(center_latitude),
    center_longitude = VALUES(center_longitude),
    source_name = VALUES(source_name),
    source_updated_at = UTC_TIMESTAMP(),
    imported_at = UTC_TIMESTAMP()
SQL);

    $existsStmt = $pdo->prepare('SELECT 1 FROM md_zip_code_shapes WHERE zip_code = ?');
    $metadataStmt = $pdo->prepare(<<<SQL
INSERT INTO md_zip_boundary_metadata
(
    source_name, source_url, source_dataset_id, source_spatial_reference,
    source_file_name, source_file_sha256, feature_count,
    inserted_count, updated_count, skipped_count
)
VALUES (?, ?, ?, 4326, ?, ?, ?, ?, ?, ?)
SQL);
    $pdo->beginTransaction();
}

$inserted = 0;
$updated = 0;
$skipped = 0;
$processed = 0;
$errors = [];
$sourceName = 'Maryland Census Data - ZIP Code Tabulation Areas (ZCTAs)';

foreach ($features as $index => $feature) {
    try {
        if (!is_array($feature)) {
            throw new RuntimeException('Feature is not an object');
        }
        $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        $geometry = is_array($feature['geometry'] ?? null) ? $feature['geometry'] : null;
        $zip = preg_replace('/\D/', '', (string)($properties['ZCTA5CE10'] ?? ''));
        $zip = str_pad($zip, 5, '0', STR_PAD_LEFT);
        if (!preg_match('/^[0-9]{5}$/', $zip)) {
            throw new RuntimeException('Missing or invalid ZCTA5CE10');
        }
        if ($geometry === null || !in_array($geometry['type'] ?? '', ['Polygon', 'MultiPolygon'], true)) {
            throw new RuntimeException('Geometry is not Polygon or MultiPolygon');
        }

        $centroid = geometryCentroid($geometry);
        if ($centroid === null) {
            throw new RuntimeException('Unable to calculate centroid');
        }

        $geometryJson = json_encode(
            $geometry,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );

        $isExisting = false;
        if (!$dryRun) {
            $existsStmt->execute([$zip]);
            $isExisting = (bool)$existsStmt->fetchColumn();
            $stmt->execute([
                ':zip_code' => $zip,
                ':geometry_json' => $geometryJson,
                ':population' => isset($properties['POP100']) ? (int)$properties['POP100'] : null,
                ':housing_units' => isset($properties['HU100']) ? (int)$properties['HU100'] : null,
                ':land_area_sq_m' => isset($properties['AREALAND']) ? (int)$properties['AREALAND'] : null,
                ':water_area_sq_m' => isset($properties['AREAWATR']) ? (int)$properties['AREAWATR'] : null,
                ':center_latitude' => round($centroid[1], 7),
                ':center_longitude' => round($centroid[0], 7),
                ':source_name' => $sourceName,
            ]);
        }

        $isExisting ? $updated++ : $inserted++;
        $processed++;

        if (!$dryRun && $processed % $batchSize === 0) {
            $pdo->commit();
            printf("Processed %d/%d features...\n", $processed, count($features));
            $pdo->beginTransaction();
        }
    } catch (Throwable $e) {
        $skipped++;
        $errors[] = sprintf('Feature %d: %s', $index + 1, $e->getMessage());
    }
}

if (!$dryRun) {
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
    $metadataStmt->execute([
        $sourceName,
        $sourceUrl,
        'eb706b48117b43d482c63d02017fc3ff_1',
        basename($file),
        hash_file('sha256', $file),
        count($features),
        $inserted,
        $updated,
        $skipped,
    ]);
}

$elapsed = microtime(true) - $started;
printf("\nImport %s.\n", $dryRun ? 'validation complete (dry run)' : 'complete');
printf("Inserted: %d\nUpdated:  %d\nSkipped:  %d\nElapsed:  %.2f seconds\n", $inserted, $updated, $skipped, $elapsed);

if ($errors !== []) {
    $logFile = dirname(__DIR__) . '/logs/zip-boundary-import-' . gmdate('Ymd-His') . '.log';
    file_put_contents($logFile, implode(PHP_EOL, $errors) . PHP_EOL);
    printf("Errors written to: %s\n", $logFile);
}

exit($skipped > 0 ? 2 : 0);
