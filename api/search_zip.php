<?php

declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/_zip_common.php';

safe_endpoint(function (): array {
    $pdo = db();
    $query = trim((string)($_GET['q'] ?? ''));
    $limit = max(1, min(50, (int)($_GET['limit'] ?? 20)));
    $digits = preg_replace('/\D/', '', $query) ?? '';

    $shapeColumns = zip_table_columns($pdo, 'md_zip_code_shapes');
    $nameExpr = isset($shapeColumns['zip_name']) ? "COALESCE(NULLIF(s.zip_name, ''), CONCAT('ZIP ', s.zip_code))" : "CONCAT('ZIP ', s.zip_code)";
    $latExpr = isset($shapeColumns['center_latitude']) ? 's.center_latitude' : 'NULL';
    $lonExpr = isset($shapeColumns['center_longitude']) ? 's.center_longitude' : 'NULL';
    $populationExpr = isset($shapeColumns['population']) ? 's.population' : 'NULL';

    $sql = "SELECT
                s.zip_code,
                {$nameExpr} AS zip_name,
                {$latExpr} AS center_latitude,
                {$lonExpr} AS center_longitude,
                {$populationExpr} AS population,
                COALESCE(c.outages, 0) AS outages,
                COALESCE(c.customers, 0) AS customers,
                COALESCE(c.percent_out, 0) AS percent_out,
                c.observed_at
            FROM md_zip_code_shapes s
            LEFT JOIN md_power_outages_zip_current c
              ON LEFT(LPAD(c.zip_code, 5, '0'), 5) = s.zip_code";
    $params = [];
    if ($query !== '') {
        $sql .= ' WHERE s.zip_code LIKE ?';
        $params[] = ($digits !== '' ? $digits : $query) . '%';
    }
    $sql .= ' ORDER BY COALESCE(c.outages, 0) DESC, s.zip_code LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['population'] = $row['population'] !== null ? (int)$row['population'] : null;
        $row['center_latitude'] = $row['center_latitude'] !== null ? (float)$row['center_latitude'] : null;
        $row['center_longitude'] = $row['center_longitude'] !== null ? (float)$row['center_longitude'] : null;
        $row['outages'] = (int)$row['outages'];
        $row['customers'] = (int)$row['customers'];
        $row['percent_out'] = (float)$row['percent_out'];
    }
    unset($row);

    return ['query' => $query, 'count' => count($rows), 'results' => $rows];
});
