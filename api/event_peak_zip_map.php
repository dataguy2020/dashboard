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
foreach ($stmt as $shape) { $g=json_decode((string)$shape['geometry_json'],true); if (($g['type']??'')==='Feature') $g=$g['geometry']; $n=$values[(string)$shape['zip_code']]??0; $fill=$n===0?'#456277':($n<500?'#35d484':($n<1500?'#2ca8ff':($n<5000?'#f7df72':($n<25000?'#f5a23b':($n<50000?'#ef515d':($n<100000?'#8b1e2d':'#111827')))))); $path=svg_path($g['coordinates']??[],$minX,$maxX,$minY,$maxY); if($path!=='') echo '<path d="'.$path.'" fill="'.$fill.'"/>'; }
echo '</g><g transform="translate(0 386)"><rect x="20" y="20" width="370" height="174" rx="10" fill="#ffffff" stroke="#c9d8e0" stroke-width="1.2"/><text x="38" y="48" font-family="Arial" font-size="17" font-weight="bold" fill="#153447">Peak ZIP customers out</text><text x="38" y="68" font-family="Arial" font-size="11" fill="#587080">ZIP local context; not a statewide total</text><line x1="38" y1="80" x2="372" y2="80" stroke="#dbe5ea"/><text x="38" y="98" font-family="Arial" font-size="10" font-weight="bold" fill="#587080">CUSTOMERS OUT</text><g font-family="Arial" font-size="11" fill="#153447"><rect x="38" y="110" width="13" height="13" rx="2" fill="#d8e4e9"/><text x="58" y="121">0</text><rect x="213" y="110" width="13" height="13" rx="2" fill="#35d484"/><text x="233" y="121">1–499</text><rect x="38" y="130" width="13" height="13" rx="2" fill="#2ca8ff"/><text x="58" y="141">500–1.5K</text><rect x="213" y="130" width="13" height="13" rx="2" fill="#f7df72"/><text x="233" y="141">1.5K–5K</text><rect x="38" y="150" width="13" height="13" rx="2" fill="#f5a23b"/><text x="58" y="161">5K–25K</text><rect x="213" y="150" width="13" height="13" rx="2" fill="#ef515d"/><text x="233" y="161">25K–50K</text><rect x="38" y="170" width="13" height="13" rx="2" fill="#8b1e2d"/><text x="58" y="181">50K–100K</text><rect x="213" y="170" width="13" height="13" rx="2" fill="#111827"/><text x="233" y="181">100K+</text></g></g></svg>';
