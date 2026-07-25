<?php
require __DIR__ . '/../config.php';
safe_endpoint(function (): array {
    $pdo = db();
    $range = strtolower((string)($_GET['range'] ?? '90d'));
    $allowed = [
        '30d' => 30,
        '90d' => 90,
        '180d' => 180,
        '1y' => 365,
        '3y' => 1095,
        'all' => null,
    ];
    if (!array_key_exists($range, $allowed)) {
        $range = '90d';
    }

    $where = "(state_code='MD' OR state_name='Maryland')";
    $params = [];
    if ($allowed[$range] !== null) {
        $cutoff = (new DateTimeImmutable('today', new DateTimeZone('UTC')))
            ->modify('-' . $allowed[$range] . ' days')
            ->format('Y-m-d');
        $where .= " AND price_date >= :cutoff";
        $params[':cutoff'] = $cutoff;
    }

    $current = $pdo->query("SELECT price_date, regular, mid_grade, premium, diesel, SOURCE source FROM usa_state_gas_prices WHERE state_code='MD' OR state_name='Maryland' ORDER BY price_date DESC LIMIT 1")->fetch() ?: null;

    $stmt = $pdo->prepare("SELECT price_date, regular, mid_grade, premium, diesel FROM usa_state_gas_prices WHERE {$where} ORDER BY price_date ASC");
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value, PDO::PARAM_STR);
    }
    $stmt->execute();
    $history = $stmt->fetchAll();

    return [
        'current' => $current,
        'history' => $history,
        'range' => $range,
        'points' => count($history),
    ];
});
