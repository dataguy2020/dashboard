<?php

declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/_zip_common.php';

safe_endpoint(function (): array {
    $pdo = db();
    $populationExpr = zip_has_column($pdo, 'md_zip_code_shapes', 'population') ? 's.population' : 'NULL';

    $sql = "SELECT
                COUNT(*) AS total_zips,
                SUM(CASE WHEN COALESCE(c.outages, 0) > 0 THEN 1 ELSE 0 END) AS affected_zips,
                COALESCE(SUM(c.outages), 0) AS customers_out,
                COALESCE(SUM(c.customers), 0) AS customers_total,
                COALESCE(MAX(c.percent_out), 0) AS highest_percent,
                COALESCE(SUM(CASE
                    WHEN {$populationExpr} IS NOT NULL AND c.percent_out > 0
                    THEN ROUND({$populationExpr} * LEAST(c.percent_out, 100) / 100)
                    ELSE 0 END), 0) AS estimated_population_affected,
                MAX(COALESCE(c.observed_at, c.last_seen_at, c.ingest_time)) AS latest
            FROM md_zip_code_shapes s
            LEFT JOIN md_power_outages_zip_current c
              ON LEFT(LPAD(c.zip_code, 5, '0'), 5) = s.zip_code";
    $summary = $pdo->query($sql)->fetch() ?: [];

    $topOutages = $pdo->query("SELECT LEFT(LPAD(zip_code, 5, '0'), 5) AS zip_code, outages, customers, percent_out, observed_at
                               FROM md_power_outages_zip_current
                               ORDER BY outages DESC, percent_out DESC
                               LIMIT 1")->fetch() ?: null;
    $topPercent = $pdo->query("SELECT LEFT(LPAD(zip_code, 5, '0'), 5) AS zip_code, outages, customers, percent_out, observed_at
                              FROM md_power_outages_zip_current
                              ORDER BY percent_out DESC, outages DESC
                              LIMIT 1")->fetch() ?: null;

    $customersOut = (int)($summary['customers_out'] ?? 0);
    $customersTotal = (int)($summary['customers_total'] ?? 0);
    $latest = $summary['latest'] ?? null;
    zip_emit_cache_headers(($latest ?? 'none') . '|' . $customersOut . '|' . $customersTotal, 60);

    return [
        'timezone' => 'UTC',
        'display_timezone' => 'America/New_York',
        'total_zips' => (int)($summary['total_zips'] ?? 0),
        'affected_zips' => (int)($summary['affected_zips'] ?? 0),
        'customers_out' => $customersOut,
        'customers_total' => $customersTotal,
        'statewide_percent_out' => $customersTotal > 0 ? ($customersOut / $customersTotal) * 100 : 0.0,
        'highest_percent' => (float)($summary['highest_percent'] ?? 0),
        'estimated_population_affected' => (int)($summary['estimated_population_affected'] ?? 0),
        'top_customers_out' => $topOutages,
        'top_percent_out' => $topPercent,
        'latest' => $latest,
    ];
});
