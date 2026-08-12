<?php

declare(strict_types=1);

use MarylandEoc\Http\Endpoint;
use MarylandEoc\Repository\PowerOutageRepository;

$bootstrap = __DIR__ . '/../src/bootstrap.php';
if (!is_file($bootstrap)) {
    // Compatibility for a partially synchronized legacy deployment. Remove
    // after production deploys the complete application artifact atomically.
    require __DIR__ . '/../config.php';
    safe_endpoint(static function (): array {
        $sql = "SELECT c.zip_code, c.source_uid, c.outages, c.customers,
                       c.percent_out, c.observed_at, c.first_seen_at,
                       c.last_seen_at, c.ingest_time, s.geometry_json
                FROM md_power_outages_zip_current c
                LEFT JOIN md_zip_code_shapes s ON s.zip_code = c.zip_code
                WHERE c.zip_code REGEXP '^[0-9]{5}$'
                ORDER BY c.outages DESC, c.zip_code";

        $features = [];
        $zips = [];
        $latest = null;
        $simplifyRing = static function (array $ring, int $maximum = 300): array {
            $count = count($ring);
            if ($count <= $maximum) {
                return $ring;
            }
            $step = (int) ceil(($count - 1) / ($maximum - 1));
            $simplified = [];
            for ($index = 0; $index < $count - 1; $index += $step) {
                $simplified[] = $ring[$index];
            }
            $simplified[] = $simplified[0];
            return $simplified;
        };
        $simplifyGeometry = static function (array $geometry) use ($simplifyRing): array {
            if (($geometry['type'] ?? null) === 'Polygon') {
                $geometry['coordinates'] = array_map($simplifyRing, $geometry['coordinates']);
            } elseif (($geometry['type'] ?? null) === 'MultiPolygon') {
                $geometry['coordinates'] = array_map(
                    static fn(array $polygon): array => array_map($simplifyRing, $polygon),
                    $geometry['coordinates'],
                );
            }
            return $geometry;
        };
        foreach (db()->query($sql) as $row) {
            $stamp = $row['observed_at'] ?: $row['last_seen_at'] ?: $row['ingest_time'];
            if ($stamp && ($latest === null || strcmp((string) $stamp, (string) $latest) > 0)) {
                $latest = $stamp;
            }
            $properties = [
                'zip_code' => (string) $row['zip_code'],
                'source_uid' => $row['source_uid'],
                'outages' => (int) $row['outages'],
                'customers' => (int) $row['customers'],
                'percent_out' => (float) $row['percent_out'],
                'observed_at' => $stamp,
                'first_seen_at' => $row['first_seen_at'],
                'last_seen_at' => $row['last_seen_at'],
                'ingest_time' => $row['ingest_time'],
            ];
            $zips[] = $properties;

            $geometry = json_decode((string) ($row['geometry_json'] ?? ''), true);
            if (($geometry['type'] ?? null) === 'Feature') {
                $geometry = $geometry['geometry'] ?? null;
            }
            if (is_array($geometry) && !empty($geometry['type']) && !empty($geometry['coordinates'])) {
                $geometry = $simplifyGeometry($geometry);
                $features[] = [
                    'type' => 'Feature',
                    'properties' => $properties,
                    'geometry' => $geometry,
                ];
            }
        }

        $outages = array_sum(array_column($zips, 'outages'));
        $customers = array_sum(array_column($zips, 'customers'));
        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'zips' => $zips,
            'count' => count($zips),
            'mapped_count' => count($features),
            'active_count' => count(array_filter(
                $zips,
                static fn(array $zip): bool => $zip['outages'] > 0,
            )),
            'totals' => [
                'outages' => $outages,
                'customers' => $customers,
                'percent_out' => $customers > 0 ? $outages / $customers * 100 : 0,
            ],
            'latest' => $latest,
            'generated_at' => gmdate('c'),
        ];
    });
}

require $bootstrap;

Endpoint::run(static fn(): array => (new PowerOutageRepository(
    db(),
    // Source outage timestamps are stored as GMT/UTC without an offset.
    new DateTimeZone('UTC'),
))->currentZipGeoJson());
