<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';

function pdf_text(string $value): string
{
    $value = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: '';
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $value);
}

function event_pdf(array $lines, array $series = [], array $counties = []): string
{
    $pages = [array_slice($lines, 0, 14)]; if ($counties) $pages[] = ["Peak county impact ranking"]; foreach (array_chunk(array_slice($lines, 14), 42) as $page) $pages[] = $page;
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $kids = [];
    foreach ($pages as $index => $pageLines) {
        $contentId = 4 + ($index * 2);
        $pageId = $contentId + 1;
        $kids[] = $pageId . ' 0 R';
        $body = "BT\n/F1 10 Tf\n50 750 Td\n";
        foreach ($pageLines as $line) $body .= '(' . pdf_text($line) . ") Tj\n0 -14 Td\n";
        $body .= "ET\n";
        if ($index === 0 && $series) { $values = array_column($series, "outages"); $max = max(1, max($values)); $left = 55; $bottom = 250; $width = 500; $height = 190; $body .= "q\n0.18 0.31 0.43 RG 0.6 w\n$left $bottom m " . ($left + $width) . " $bottom l S\n$left $bottom m $left " . ($bottom + $height) . " l S\n"; $count = count($values); foreach ($values as $i => $value) { $x = $left + ($count === 1 ? $width / 2 : $i * $width / ($count - 1)); $y = $bottom + ($value / $max * $height); $body .= ($i === 0 ? "$x $y m\n" : "$x $y l\n"); } $body .= "0.12 0.55 0.86 RG 2 w S\n"; foreach ($values as $i => $value) { $x = $left + ($count === 1 ? $width / 2 : $i * $width / ($count - 1)); $y = $bottom + ($value / $max * $height); $body .= "0.12 0.55 0.86 rg $x $y 3 3 re f\n"; } $body .= "BT /F1 11 Tf 55 465 Td (County outage trend across event snapshots) Tj ET\n"; $body .= "BT /F1 8 Tf 55 235 Td (First capture) Tj 420 0 Td (Peak scale: " . pdf_text(number_format($max)) . ") Tj ET\nQ\n"; }
        if ($index === 1 && $counties) { $top = array_slice($counties, 0, 10); $maxCounty = max(1, max(array_column($top, "outages"))); $body .= "q\n0.18 0.31 0.43 RG 0.5 w\n55 180 m 55 650 l S\n"; foreach ($top as $i => $county) { $y = 610 - ($i * 40); $w = 430 * ((int) $county["outages"] / $maxCounty); $body .= "0.93 0.35 0.25 rg 55 $y $w 22 re f\n"; $body .= "BT /F1 9 Tf 55 " . ($y + 25) . " Td (" . pdf_text((string) $county["area"]) . ") Tj ET\n"; $body .= "BT /F1 9 Tf " . (65 + $w) . " " . ($y + 7) . " Td (" . pdf_text(number_format((int) $county["outages"])) . ") Tj ET\n"; } $body .= "BT /F1 11 Tf 55 690 Td (Peak county outages) Tj ET\nQ\n"; }
        $objects[$contentId] = '<< /Length ' . strlen($body) . " >>\nstream\n" . $body . 'endstream';
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 3 0 R >> >> /MediaBox [0 0 612 792] /Contents ' . $contentId . ' 0 R >>';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pages) . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (max(array_keys($objects)) + 1) . "\n0000000000 65535 f \n";
    for ($id = 1; $id <= max(array_keys($objects)); $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id] ?? 0) . "\n";
    return $pdf . 'trailer << /Size ' . (max(array_keys($objects)) + 1) . ' /Root 1 0 R >>' . "\nstartxref\n" . $xref . "\n%%EOF\n";
}

try {
    $eventId = (int) ($_GET['event_id'] ?? 0);
    if ($eventId < 1) throw new RuntimeException('A valid event_id is required.');
    $pdo = db();
    $q = $pdo->prepare('SELECT event_id,event_name,event_description,status,started_at,ended_at FROM operations_events WHERE event_id=?');
    $q->execute([$eventId]);
    $event = $q->fetch();
    if (!$event) throw new RuntimeException('Event not found.');
    $q = $pdo->prepare('SELECT captured_at,trigger_type,summary_json,payload_json FROM operations_event_snapshots WHERE event_id=? ORDER BY captured_at');
    $q->execute([$eventId]);
    $snapshots = $q->fetchAll();
    $lines = [
        'Chesapeake Operations Dashboard', 'Operational Event Report', '',
        'Event: ' . $event['event_name'], 'Status: ' . $event['status'],
        'Started: ' . $event['started_at'] . ' ET', 'Ended: ' . ($event['ended_at'] ?: 'Active'),
        'Snapshots: ' . count($snapshots), 'Generated: ' . date('Y-m-d h:i A T'),
        'Notes: ' . ($event['event_description'] ?: 'None supplied.'), '',
        'Snapshot timeline',
        'Captured ET | Trigger | Alerts | County outages | Roads | Flood gauges | FAA impacts',
    ];
    foreach ($snapshots as $snapshot) {
        $summary = json_decode((string) $snapshot['summary_json'], true) ?: [];
        $series[] = ["outages" => (int) ($summary["customers_out"] ?? 0)];
        $lines[] = sprintf('%s | %s | %s | %s | %s | %s | %s', $snapshot['captured_at'], $snapshot['trigger_type'], $summary['active_alerts'] ?? '—', $summary['customers_out'] ?? '—', $summary['road_closures'] ?? '—', $summary['flood_stage_gauges'] ?? '—', $summary['airports_impacted'] ?? '—');
    }
    $lines[] = '';
    $lines[] = 'Scope: Each snapshot preserves the source-backed county/ZIP outage, weather, road,';
    $lines[] = 'river, METAR, FAA, Maryland gas-price, and valid news records available at capture time.';
    $lines[] = 'Raw snapshot records are available from Event Capture as JSON downloads.';
    $peakCounties = [];
    if ($series) {
        $startSummary = json_decode((string) $snapshots[0]["summary_json"], true) ?: [];
        $endSummary = json_decode((string) $snapshots[count($snapshots) - 1]["summary_json"], true) ?: [];
        $peakIndex = array_keys(array_column($series, "outages"), max(array_column($series, "outages")))[0];
        $peak = $snapshots[$peakIndex]; $peakSummary = json_decode((string) $peak["summary_json"], true) ?: [];
        $peakPayload = json_decode((string) $peak["payload_json"], true) ?: [];
        $peakCounties = is_array($peakPayload["county"] ?? null) ? $peakPayload["county"] : [];
        usort($peakCounties, static fn(array $a, array $b): int => (int) $b["outages"] <=> (int) $a["outages"]);
        $represented = (int) ($peakSummary["customers_represented"] ?? 0);
        $percentage = $represented > 0 ? number_format(((int) $peakSummary["customers_out"] / $represented) * 100, 2) . "%" : "Unavailable";
        $startOut = (int) ($startSummary["customers_out"] ?? 0); $peakOut = (int) ($peakSummary["customers_out"] ?? 0); $endOut = (int) ($endSummary["customers_out"] ?? 0);
        $coverage = []; foreach (["county", "zips", "alerts", "roads", "rivers", "metar", "faa", "gas", "news"] as $source) if (array_key_exists($source, $peakPayload)) $coverage[] = $source;
        array_splice($lines, 10, 0, [
            "Impact analysis",
            "Start county outages: " . number_format($startOut) . " at " . $snapshots[0]["captured_at"] . " ET",
            "Peak county outages: " . number_format($peakOut) . " at " . $peak["captured_at"] . " ET",
            "End county outages: " . number_format($endOut) . " at " . $snapshots[count($snapshots) - 1]["captured_at"] . " ET",
            "Change from peak to end: " . number_format($endOut - $peakOut) . " customers",
            "Peak represented-customer impact: " . $percentage,
            "Peak snapshot source coverage: " . ($coverage ? implode(", ", $coverage) : "summary only"),
            "Graphics: outage trend and ranked peak-county impact are included in this report."
        ]);
    }

    $filename = 'chesapeake-event-' . $eventId . '-report.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo event_pdf($lines, $series, $peakCounties ?? []);
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unable to generate event report: ' . $e->getMessage();
}
