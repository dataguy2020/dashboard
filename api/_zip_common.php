<?php

declare(strict_types=1);

/** @return array<string,bool> */
function zip_table_columns(PDO $pdo, string $table): array
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }

    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    $columns = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $column) {
        $columns[(string)$column] = true;
    }
    return $cache[$table] = $columns;
}

function zip_has_column(PDO $pdo, string $table, string $column): bool
{
    return isset(zip_table_columns($pdo, $table)[$column]);
}

function zip_column_expr(PDO $pdo, string $tableAlias, string $table, string $column, string $fallback = 'NULL'): string
{
    return zip_has_column($pdo, $table, $column)
        ? sprintf('%s.`%s`', $tableAlias, str_replace('`', '', $column))
        : $fallback;
}

/** @return array<string,mixed>|null */
function zip_decode_geometry(?string $value): ?array
{
    if ($value === null || trim($value) === '') {
        return null;
    }
    $decoded = json_decode($value, true);
    if (!is_array($decoded)) {
        return null;
    }
    if (($decoded['type'] ?? null) === 'Feature') {
        $decoded = $decoded['geometry'] ?? null;
    }
    if (!is_array($decoded) || !isset($decoded['type'], $decoded['coordinates'])) {
        return null;
    }
    if (!in_array($decoded['type'], ['Polygon', 'MultiPolygon'], true)) {
        return null;
    }
    return $decoded;
}

function zip_clean_code(mixed $value): string
{
    $digits = preg_replace('/\D/', '', (string)$value) ?? '';
    return strlen($digits) === 5 ? $digits : '';
}

function zip_range_start(string $range, DateTimeImmutable $latest): ?DateTimeImmutable
{
    return match ($range) {
        '24h' => $latest->modify('-24 hours'),
        '30d' => $latest->modify('-30 days'),
        '90d' => $latest->modify('-90 days'),
        '1y' => $latest->modify('-1 year'),
        'all' => null,
        default => $latest->modify('-7 days'),
    };
}

/** @param array<int,array<string,mixed>> $rows
 *  @return array<int,array<string,mixed>>
 */
function zip_downsample(array $rows, int $maximum = 1000): array
{
    $count = count($rows);
    if ($count <= $maximum) {
        return $rows;
    }
    $step = $count / $maximum;
    $result = [];
    for ($index = 0.0; (int)$index < $count; $index += $step) {
        $result[] = $rows[(int)$index];
    }
    return $result;
}

function zip_emit_cache_headers(string $etagSeed, int $maxAge = 60): void
{
    $etag = '"' . hash('sha256', $etagSeed) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=' . max(0, $maxAge) . ', must-revalidate');
    $requestEtag = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    if ($requestEtag !== '' && hash_equals($etag, $requestEtag)) {
        http_response_code(304);
        exit;
    }
}
