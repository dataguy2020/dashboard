#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}
$input = $argv[1] ?? dirname(__DIR__) . '/data/Maryland_ZCTAs.geojson';
$output = $argv[2] ?? dirname(__DIR__) . '/data/Maryland_ZCTAs.min.geojson';
if (!is_file($input)) {
    fwrite(STDERR, "Input not found: {$input}\n");
    exit(1);
}
$data = json_decode((string)file_get_contents($input), true, 512, JSON_THROW_ON_ERROR);
$features = [];
foreach (($data['features'] ?? []) as $feature) {
    $p = $feature['properties'] ?? [];
    $features[] = [
        'type' => 'Feature',
        'properties' => [
            'ZCTA5CE10' => $p['ZCTA5CE10'] ?? null,
            'POP100' => $p['POP100'] ?? null,
            'HU100' => $p['HU100'] ?? null,
            'AREALAND' => $p['AREALAND'] ?? null,
            'AREAWATR' => $p['AREAWATR'] ?? null,
        ],
        'geometry' => $feature['geometry'] ?? null,
    ];
}
$out = ['type' => 'FeatureCollection', 'features' => $features];
file_put_contents($output, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
printf("Wrote %d features to %s\n", count($features), $output);
printf("Input: %.2f MB; Output: %.2f MB\n", filesize($input)/1048576, filesize($output)/1048576);
