<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $pdo = db();
    $sql = "
        SELECT
            s.zip_code,
            COALESCE(s.zip_name, CONCAT('ZIP ', s.zip_code)) AS zip_name,
            s.population,
            s.housing_units,
            s.land_area_sq_m,
            s.water_area_sq_m,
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
          ON c.zip_code = s.zip_code
        WHERE s.geometry_json IS NOT NULL
          AND TRIM(s.geometry_json) <> ''
        ORDER BY outages DESC, s.zip_code
    ";

    $features = [];
    $latest = null;
    $affected = 0;
    $totalOut = 0;
    $totalCustomers = 0;
    $estimatedPopulation = 0;
    $topOutages = null;
    $topPercent = null;

    foreach ($pdo->query($sql)->fetchAll() as $row) {
        $geometry = json_decode((string)$row['geometry_json'], true);
        if (($geometry['type'] ?? null) === 'Feature') $geometry = $geometry['geometry'] ?? null;
        if (!is_array($geometry) || empty($geometry['type']) || empty($geometry['coordinates'])) continue;

        $outages = (int)$row['outages'];
        $customers = (int)$row['customers'];
        $percent = (float)$row['percent_out'];
        $population = $row['population'] !== null ? (int)$row['population'] : null;
        $estimate = ($population !== null && $percent > 0) ? (int)round($population * min($percent, 100) / 100) : null;
        $stamp = $row['observed_at'] ?: $row['last_seen_at'] ?: $row['ingest_time'];
        if ($stamp && ($latest === null || strcmp((string)$stamp, (string)$latest) > 0)) $latest = $stamp;

        if ($outages > 0) $affected++;
        $totalOut += $outages;
        $totalCustomers += $customers;
        if ($estimate !== null) $estimatedPopulation += $estimate;
        if ($topOutages === null || $outages > $topOutages['outages']) $topOutages = ['zip_code'=>$row['zip_code'],'outages'=>$outages];
        if ($topPercent === null || $percent > $topPercent['percent_out']) $topPercent = ['zip_code'=>$row['zip_code'],'percent_out'=>$percent];

        $features[] = [
            'type' => 'Feature',
            'properties' => [
                'zip_code' => $row['zip_code'],
                'zip_name' => $row['zip_name'],
                'population' => $population,
                'housing_units' => $row['housing_units'] !== null ? (int)$row['housing_units'] : null,
                'land_area_sq_m' => $row['land_area_sq_m'] !== null ? (int)$row['land_area_sq_m'] : null,
                'water_area_sq_m' => $row['water_area_sq_m'] !== null ? (int)$row['water_area_sq_m'] : null,
                'outages' => $outages,
                'customers' => $customers,
                'percent_out' => $percent,
                'estimated_population_affected' => $estimate,
                'observed_at' => $row['observed_at'],
                'first_seen_at' => $row['first_seen_at'],
                'last_seen_at' => $row['last_seen_at'],
                'ingest_time' => $row['ingest_time'],
            ],
            'geometry' => $geometry,
        ];
    }

    return [
        'type' => 'FeatureCollection',
        'features' => $features,
        'count' => count($features),
        'latest' => $latest,
        'summary' => [
            'zcta_count' => count($features),
            'affected_zip_count' => $affected,
            'total_outages' => $totalOut,
            'total_customers' => $totalCustomers,
            'statewide_percent_out' => $totalCustomers > 0 ? ($totalOut / $totalCustomers) * 100 : 0,
            'estimated_population_affected' => $estimatedPopulation,
            'top_outages' => $topOutages,
            'top_percent' => $topPercent,
        ],
        'generated_at' => gmdate('c'),
    ];
});
