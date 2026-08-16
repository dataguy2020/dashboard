<?php
declare(strict_types=1);
require __DIR__ . '/../config.php';
function svg_path(array $coords, float $minX, float $maxX, float $minY, float $maxY): string {
    if (isset($coords[0]) && is_numeric($coords[0])) return '';
    $out = '';
    $walk = function ($ring) use (&$out, $minX, $maxX, $minY, $maxY): void {
        if (!is_array($ring) || !isset($ring[0][0]) || !is_numeric($ring[0][0])) return;
        foreach ($ring as $i => $point) { $x = 20 + (($point[0] - $minX) / ($maxX - $minX)) * 760; $y = 20 + (($maxY - $point[1]) / ($maxY - $minY)) * 560; $out .= ($i ? 'L' : 'M') . round($x, 1) . ' ' . round($y, 1); } $out .= 'Z';
    };
    $iterate = function ($v) use (&$iterate, $walk): void { if (isset($v[0][0]) && is_numeric($v[0][0])) { $walk($v); return; } foreach ($v as $x) if (is_array($x)) $iterate($x); };
    $iterate($coords); return $out;
}
$eventId = (int) ($_GET['event_id'] ?? 0); $pdo = db();
$q = $pdo->prepare("SELECT payload_json FROM operations_event_snapshots WHERE event_id=? ORDER BY CAST(JSON_UNQUOTE(JSON_EXTRACT(summary_json,'$.customers_out')) AS UNSIGNED) DESC,captured_at ASC LIMIT 1"); $q->execute([$eventId]); $row = $q->fetch();
$payload = $row ? json_decode((string) $row['payload_json'], true) : []; $values = [];
foreach (($payload['zips'] ?? []) as $zip) $values[(string) $zip['zip_code']] = (int) $zip['outages'];
$minX=-79.55;$maxX=-74.95;$minY=37.85;$maxY=40.25;
header('Content-Type: image/svg+xml; charset=utf-8'); echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 600"><rect width="800" height="600" fill="#edf4f7"/><g stroke="#6a8391" stroke-width=".45">';
$stmt = $pdo->query("SELECT zip_code,geometry_json FROM md_zip_code_shapes WHERE geometry_json IS NOT NULL");
foreach ($stmt as $shape) { $g=json_decode((string)$shape['geometry_json'],true); if (($g['type']??'')==='Feature') $g=$g['geometry']; $n=$values[(string)$shape['zip_code']]??0; $fill=$n===0?'#d8e4e9':($n<10?'#f5dc6a':($n<100?'#f1a13b':($n<1000?'#e75a48':'#ae1e3c'))); $path=svg_path($g['coordinates']??[],$minX,$maxX,$minY,$maxY); if($path!=='') echo '<path d="'.$path.'" fill="'.$fill.'"/>'; }
echo '</g><rect x="22" y="22" width="238" height="72" rx="5" fill="white" opacity=".93"/><text x="34" y="48" font-family="Arial" font-size="16" font-weight="bold" fill="#153447">ZIP outages at county peak</text><text x="34" y="72" font-family="Arial" font-size="12" fill="#3f5d6d">0  ·  1–9  ·  10–99  ·  100–999  ·  1,000+</text></svg>';
