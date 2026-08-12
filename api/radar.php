<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60, stale-while-revalidate=120');

$url = 'https://api.rainviewer.com/public/weather-maps.json';
$context = stream_context_create([
    'http' => [
        'timeout' => 8,
        'user_agent' => 'Chesapeake-Operations-Dashboard/1.0',
        'ignore_errors' => true,
    ],
]);

$raw = @file_get_contents($url, false, $context);
if ($raw === false) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'RainViewer radar metadata is unavailable.']);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data) || empty($data['host']) || empty($data['radar']['past'])) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'RainViewer returned an invalid radar manifest.']);
    exit;
}

$frames = [];
foreach ($data['radar']['past'] as $frame) {
    if (!isset($frame['time'], $frame['path'])) {
        continue;
    }
    $frames[] = [
        'time' => (int)$frame['time'],
        'path' => (string)$frame['path'],
    ];
}

if (!$frames) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'No RainViewer radar frames are currently available.']);
    exit;
}

echo json_encode([
    'ok' => true,
    'data' => [
        'host' => rtrim((string)$data['host'], '/'),
        'generated' => time(),
        'frames' => $frames,
        'native_max_zoom' => 7,
        'attribution' => 'Radar © RainViewer',
    ],
], JSON_UNESCAPED_SLASHES);
