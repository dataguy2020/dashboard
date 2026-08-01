<?php

declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/_zip_common.php';

safe_endpoint(function (): array {
    $pdo = db();
    $shapeTable = 'md_zip_code_shapes';

    $zipName = zip_column_expr($pdo, 's', $shapeTable, 'zip_name', "CONCAT('ZIP ', s.zip_code)");
    $population = zip_column_expr($pdo, 's', $shapeTable, 'population');
    $housing = zip_column_expr($pdo, 's', $shapeTable, 'housing_units');
    $land = zip_column_expr($pdo, 's', $shapeTable, 'land_area_sq_m');
    $water = zip_column_expr($pdo, 's', $shapeTable, 'water_area_sq_m');
    $centerLat = zip_column_expr($pdo, 's', $shapeTable, 'center_latitude');
    $centerLon = zip_column_expr($pdo, 's', $shapeTable, 'center_longitude');
    $sourceName = zip_column_expr($pdo, 's', $shapeTable, 'source_name', "'Maryland ZCTAs'");
    $sourceUpdated = zip_column_expr($pdo, 's', $shapeTable, 'source_updated_at');
    $importedAt = zip_has_column($pdo, $shapeTable, 'imported_at')
        ? 's.imported_at'
        : (zip_has_column($pdo, $shapeTable, 'ingested_at') ? 's.ingested_at' : 'NULL');

    $sql = "SELECT
                s.zip_code,
                {$zipName} AS zip_name,
                {$population} AS population,
                {$housing} AS housing_units,
                {$land} AS land_area_sq_m,
                {$water} AS water_area_sq_m,
                {$centerLat} AS center_latitude,
                {$centerLon} AS center_longitude,
                {$sourceName} AS source_name,
                {$sourceUpdated} AS source_updated_at,
                {$importedAt} AS imported_at,
                s.geometry_json,
                COALESCE(c.outages, 0) AS outages,
                COALESCE(c.customers, 0) AS customers,
                COALESCE(c.percent_out, 0) AS percent_out,
                c.observed_at,
                c.first_seen_at,
                c.last_seen_at,
                c.ingest_time
            FROM md_zip_code_shapes s
            LEFT JOIN md_power_outages_zip_current c
              ON LEFT(LPAD(c.zip_code, 5, '0'), 5) = s.zip_code
            WHERE s.geometry_json IS NOT NULL
              AND TRIM(s.geometry_json) <> ''
            ORDER BY outages DESC, s.zip_code";

    $features = [];
    $latest = null;
    $affected = 0;
    $totalOutages = 0;
    $totalCustomers = 0;
    $estimatedPopulationAffected = 0;
    $topOutages = null;
    $topPercent = null;

    foreach ($pdo->query($sql) as $row) {
        $geometry = zip_decode_geometry((string)$row['geometry_json']);
        if ($geometry === null) {
            continue;
        }

        $outages = (int)$row['outages'];
        $customers = (int)$row['customers'];
        $percent = (float)$row['percent_out'];
        $populationValue = $row['population'] !== null ? (int)$row['population'] : null;
        $estimate = $populationValue !== null && $percent > 0
            ? (int)round($populationValue * min($percent, 100.0) / 100.0)
            : null;
        $timestamp = $row['observed_at'] ?: $row['last_seen_at'] ?: $row['ingest_time'];

        if ($timestamp && ($latest === null || strcmp((string)$timestamp, (string)$latest) > 0)) {
            $latest = $timestamp;
        }
        if ($outages > 0) {
            $affected++;
        }
        $totalOutages += $outages;
        $totalCustomers += $customers;
        if ($estimate !== null) {
            $estimatedPopulationAffected += $estimate;
        }
        if ($topOutages === null || $outages > $topOutages['outages']) {
            $topOutages = ['zip_code' => $row['zip_code'], 'outages' => $outages];
        }
        if ($topPercent === null || $percent > $topPercent['percent_out']) {
            $topPercent = ['zip_code' => $row['zip_code'], 'percent_out' => $percent];
        }

        $features[] = [
            'type' => 'Feature',
            'id' => (string)$row['zip_code'],
            'properties' => [
                'zip_code' => (string)$row['zip_code'],
                'zip_name' => (string)$row['zip_name'],
                'population' => $populationValue,
                'housing_units' => $row['housing_units'] !== null ? (int)$row['housing_units'] : null,
                'land_area_sq_m' => $row['land_area_sq_m'] !== null ? (int)$row['land_area_sq_m'] : null,
                'water_area_sq_m' => $row['water_area_sq_m'] !== null ? (int)$row['water_area_sq_m'] : null,
                'center_latitude' => $row['center_latitude'] !== null ? (float)$row['center_latitude'] : null,
                'center_longitude' => $row['center_longitude'] !== null ? (float)$row['center_longitude'] : null,
                'outages' => $outages,
                'customers' => $customers,
                'percent_out' => $percent,
                'estimated_population_affected' => $estimate,
                'observed_at' => $row['observed_at'],
                'first_seen_at' => $row['first_seen_at'],
                'last_seen_at' => $row['last_seen_at'],
                'ingest_time' => $row['ingest_time'],
                'source_name' => $row['source_name'],
                'source_updated_at' => $row['source_updated_at'],
                'boundary_imported_at' => $row['imported_at'],
            ],
            'geometry' => $geometry,
        ];
    }

    zip_emit_cache_headers(($latest ?? 'none') . '|' . count($features) . '|' . $totalOutages, 60);

    return [
        'type' => 'FeatureCollection',
        'features' => $features,
        'count' => count($features),
        'latest' => $latest,
        'timezone' => 'UTC',
        'display_timezone' => 'America/New_York',
        'summary' => [
            'zcta_count' => count($features),
            'affected_zip_count' => $affected,
            'total_outages' => $totalOutages,
            'total_customers' => $totalCustomers,
            'statewide_percent_out' => $totalCustomers > 0 ? ($totalOutages / $totalCustomers) * 100 : 0.0,
            'estimated_population_affected' => $estimatedPopulationAffected,
            'top_outages' => $topOutages,
            'top_percent' => $topPercent,
        ],
    ];
});
