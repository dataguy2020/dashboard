<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $sql = "
        SELECT
            c.zip_code,
            c.zip_name,
            c.outages,
            c.customers,
            c.percent_out,
            c.source_timestamp,
            c.ingest_time,
            s.geometry_json
        FROM md_power_outages_zipcode_current c
        INNER JOIN md_zip_code_shapes s ON s.zip_code = c.zip_code
        WHERE s.geometry_json IS NOT NULL
          AND TRIM(s.geometry_json) <> ''
        ORDER BY c.outages DESC, c.zip_code
    ";

    $features = [];
    $latest = null;
    foreach (db()->query($sql)->fetchAll() as $row) {
        $geometry = json_decode((string)$row['geometry_json'], true);
        if (!is_array($geometry)) {
            continue;
        }
        if (($geometry['type'] ?? null) === 'Feature') {
            $geometry = $geometry['geometry'] ?? null;
        }
        if (!is_array($geometry) || empty($geometry['type']) || empty($geometry['coordinates'])) {
            continue;
        }
        $stamp = $row['source_timestamp'] ?: $row['ingest_time'];
        if ($stamp && ($latest === null || strcmp((string)$stamp, (string)$latest) > 0)) {
            $latest = $stamp;
        }
        $features[] = [
            'type' => 'Feature',
            'properties' => [
                'zip_code' => $row['zip_code'],
                'zip_name' => $row['zip_name'],
                'outages' => (int)$row['outages'],
                'customers' => (int)$row['customers'],
                'percent_out' => (float)$row['percent_out'],
                'source_timestamp' => $stamp,
            ],
            'geometry' => $geometry,
        ];
    }

    return [
        'type' => 'FeatureCollection',
        'features' => $features,
        'count' => count($features),
        'latest' => $latest,
        'generated_at' => gmdate('c'),
    ];
});
