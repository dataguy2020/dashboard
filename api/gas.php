<?php
require __DIR__ . '/../config.php';
safe_endpoint(function (): array {
    $pdo=db();
    $current=$pdo->query("SELECT price_date, regular, mid_grade, premium, diesel, SOURCE source FROM usa_state_gas_prices WHERE state_code='MD' OR state_name='Maryland' ORDER BY price_date DESC LIMIT 1")->fetch() ?: null;
    $history=$pdo->query("SELECT price_date, regular, mid_grade, premium, diesel FROM usa_state_gas_prices WHERE state_code='MD' OR state_name='Maryland' ORDER BY price_date DESC LIMIT 30")->fetchAll();
    return ['current'=>$current,'history'=>array_reverse($history)];
});
