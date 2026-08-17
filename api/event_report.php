<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';

function event_comment_time(string $value): string
{
    try { return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d g:i A T'); }
    catch (Throwable) { return $value; }
}

function pdf_text(string $value): string
{
    $value = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: '';
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $value);
}

function event_pdf(array $lines, array $series = [], array $counties = [], array $media = []): string
{
    $pages = [array_slice($lines, 0, 14)]; if ($counties) $pages[] = ["Peak county impact ranking"]; foreach (array_chunk(array_slice($lines, 14), 42) as $page) $pages[] = $page; foreach ($media as $item) $pages[] = ['__event_image' => $item];
    $imageObjectStart = 4 + (count($pages) * 2); $imageCount = 0;
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $kids = [];
    foreach ($pages as $index => $pageLines) {
        $contentId = 4 + ($index * 2);
        $pageId = $contentId + 1;
        $kids[] = $pageId . ' 0 R';
        $imagePage = isset($pageLines['__event_image']); $imageObjectId = null;
        if ($imagePage) {
            $item = $pageLines['__event_image']; $jpg = (string) file_get_contents($item['path']); $imageObjectId = $imageObjectStart + $imageCount++;
            $widthPx = max(1, (int) $item['width']); $heightPx = max(1, (int) $item['height']);
            $scale = min(500 / $widthPx, 620 / $heightPx); $drawWidth = $widthPx * $scale; $drawHeight = $heightPx * $scale;
            $x = (612 - $drawWidth) / 2; $y = 80 + (620 - $drawHeight) / 2;
            $body = "BT\n/F1 14 Tf\n50 755 Td\n(Event image attachment) Tj\n/F1 10 Tf\n0 -18 Td\n(" . pdf_text($item['caption']) . ") Tj\n0 -14 Td\n(" . pdf_text($item['created_at'] . ' ET') . ") Tj\nET\nq\n$drawWidth 0 0 $drawHeight $x $y cm\n/Im1 Do\nQ\n";
            $objects[$imageObjectId] = '<< /Type /XObject /Subtype /Image /Width ' . $widthPx . ' /Height ' . $heightPx . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($jpg) . " >>\nstream\n" . $jpg . "\nendstream";
        } else {
            $body = "BT\n/F1 10 Tf\n50 750 Td\n";
            foreach ($pageLines as $line) $body .= '(' . pdf_text($line) . ") Tj\n0 -14 Td\n";
            $body .= "ET\n";
        }
        if ($index === 0 && $series) { $values = array_column($series, "outages"); $max = max(1, max($values)); $left = 55; $bottom = 270; $width = 500; $height = 170; $body .= "q\n0.18 0.31 0.43 RG 0.6 w\n$left $bottom m " . ($left + $width) . " $bottom l S\n$left $bottom m $left " . ($bottom + $height) . " l S\n"; $count = count($values); foreach ($values as $i => $value) { $x = $left + ($count === 1 ? $width / 2 : $i * $width / ($count - 1)); $y = $bottom + ($value / $max * $height); $body .= ($i === 0 ? "$x $y m\n" : "$x $y l\n"); } $body .= "0.12 0.55 0.86 RG 2 w S\n"; foreach ($values as $i => $value) { $x = $left + ($count === 1 ? $width / 2 : $i * $width / ($count - 1)); $y = $bottom + ($value / $max * $height); $body .= "0.12 0.55 0.86 rg $x $y 3 3 re f\n"; $stamp = trim((string) ($series[$i]['captured_at'] ?? '')); $label = $stamp && strtotime($stamp) !== false ? date('g:i A', strtotime($stamp)) : 'Capture ' . ($i + 1); $labelX = $x - 12; $body .= "BT /F1 6.5 Tf $labelX 252 Td (" . pdf_text($label) . ") Tj ET\n"; } $body .= "BT /F1 11 Tf 55 465 Td (County outage trend across event snapshots) Tj ET\n"; $body .= "BT /F1 7 Tf 55 238 Td (Capture time ET) Tj 410 0 Td (Peak scale: " . pdf_text(number_format($max)) . ") Tj ET\nQ\n"; }
        if ($index === 1 && $counties) { $top = array_slice($counties, 0, 10); $maxCounty = max(1, max(array_column($top, "outages"))); $body .= "q\n0.18 0.31 0.43 RG 0.5 w\n55 180 m 55 650 l S\n"; foreach ($top as $i => $county) { $y = 610 - ($i * 40); $w = 430 * ((int) $county["outages"] / $maxCounty); $body .= "0.93 0.35 0.25 rg 55 $y $w 22 re f\n"; $body .= "BT /F1 9 Tf 55 " . ($y + 25) . " Td (" . pdf_text((string) $county["area"]) . ") Tj ET\n"; $body .= "BT /F1 9 Tf " . (65 + $w) . " " . ($y + 7) . " Td (" . pdf_text(number_format((int) $county["outages"])) . ") Tj ET\n"; } $body .= "BT /F1 11 Tf 55 690 Td (Peak county outages) Tj ET\nQ\n"; }
        $objects[$contentId] = '<< /Length ' . strlen($body) . " >>\nstream\n" . $body . 'endstream';
        $resources = '<< /Font << /F1 3 0 R >>' . ($imageObjectId ? ' /XObject << /Im1 ' . $imageObjectId . ' 0 R >>' : '') . ' >>';
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /Resources ' . $resources . ' /MediaBox [0 0 612 792] /Contents ' . $contentId . ' 0 R >>';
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
    $template = strtolower(trim((string) ($_GET['template'] ?? 'operational')));
    $templates = [
        'executive' => 'Executive Briefing',
        'operational' => 'Operational Briefing',
        'public' => 'Public Information Briefing',
        'after-action' => 'After-Action Report',
    ];
    if (!isset($templates[$template])) throw new RuntimeException('Unsupported report template.');
    $templateLabel = $templates[$template];
    $pdo = db();
    $q = $pdo->prepare('SELECT event_id,event_name,event_description,status,started_at,ended_at FROM operations_events WHERE event_id=?');
    $q->execute([$eventId]);
    $event = $q->fetch();
    if (!$event) throw new RuntimeException('Event not found.');
    $q = $pdo->prepare('SELECT captured_at,trigger_type,summary_json,payload_json FROM operations_event_snapshots WHERE event_id=? ORDER BY captured_at');
    $q->execute([$eventId]);
    $snapshots = $q->fetchAll();
    $lines = [
        'Chesapeake Operations Dashboard', $templateLabel, '',
        'Event: ' . $event['event_name'], 'Status: ' . $event['status'],
        'Started: ' . $event['started_at'] . ' ET', 'Ended: ' . ($event['ended_at'] ?: 'Active'),
        'Snapshots: ' . count($snapshots), 'Generated: ' . date('Y-m-d h:i A T'), 'Template: ' . $templateLabel,
        'Notes: ' . ($event['event_description'] ?: 'None supplied.'), '',
        'Snapshot timeline',
        'Captured ET | Trigger | Alerts | County outages | Roads | Flood gauges | FAA impacts',
    ];
    foreach ($snapshots as $snapshot) {
        $summary = json_decode((string) $snapshot['summary_json'], true) ?: [];
        $series[] = ["outages" => (int) ($summary["customers_out"] ?? 0), "captured_at" => (string) $snapshot["captured_at"]];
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

    $q = $pdo->prepare('SELECT occurred_at,category,title,details FROM operations_event_timeline WHERE event_id=? ORDER BY occurred_at,timeline_id');
    $q->execute([$eventId]);
    $timeline = $q->fetchAll();

    $q = $pdo->prepare('SELECT comment_id,comment_text,created_at FROM operations_event_comments WHERE event_id=? ORDER BY created_at,comment_id');
    $q->execute([$eventId]); $comments = $q->fetchAll();
    $q = $pdo->prepare('SELECT m.media_id,m.comment_id,m.stored_name,m.original_name,m.width,m.height,m.uploaded_at,c.created_at,c.comment_text FROM operations_event_media m LEFT JOIN operations_event_comments c ON c.comment_id=m.comment_id WHERE m.event_id=? ORDER BY m.uploaded_at,m.media_id');
    $q->execute([$eventId]); $reportMedia = [];
    foreach ($q->fetchAll() as $media) {
        $path = __DIR__ . '/../storage/event-media/' . basename((string) $media['stored_name']);
        if (is_file($path) && @getimagesize($path)) $reportMedia[] = ['path' => $path, 'width' => (int) $media['width'], 'height' => (int) $media['height'], 'caption' => 'Image: ' . $media['original_name'] . ($media['comment_text'] ? ' — ' . $media['comment_text'] : ''), 'created_at' => event_comment_time((string) $media['uploaded_at'])];
    }

    $lines[] = '';
    $lines[] = 'Template narrative';
    if ($template === 'executive') {
        $lines[] = 'Decision focus: peak impact, current status, restoration direction, and material operating conditions.';
        $lines[] = 'Use with leadership briefings; detailed source records remain available in the appendices and JSON snapshots.';
    } elseif ($template === 'public') {
        $lines[] = 'Public-information focus: clearly state observed impacts and source timestamps; avoid unsupported restoration estimates.';
        $lines[] = 'County statewide outages and ZIP outage context are intentionally kept separate and are never added together.';
    } elseif ($template === 'after-action') {
        $lines[] = 'After-action focus: preserved operational conditions, decisions/timeline, peak impacts, and data limitations.';
        $lines[] = 'Review the timeline and snapshot index to identify gaps before finalizing lessons learned.';
    } else {
        $lines[] = 'Operational focus: use the snapshot timeline, peak-county ranking, and source-coverage notes for briefing and planning.';
        $lines[] = 'This report contains observed source data, not forecasts of restoration, damage, cost, or resource requirements.';
    }

    $lines[] = '';
    $lines[] = 'Appendix A — Data sources and method';
    $lines[] = 'County outages: latest county snapshot at each capture; this is the statewide outage total used for impact calculations.';
    $lines[] = 'ZIP outages: local context only, matched to the closest available ZIP snapshot; never added to county statewide totals.';
    $lines[] = 'Other captured sources when available: NWS alerts, road closures, NWPS gauges, METAR/FAA, gas prices, and public news.';
    $lines[] = 'Peak impact: highest preserved county customers-out value; ties use the earliest captured snapshot.';

    $lines[] = '';
    $lines[] = 'Appendix B — Data availability and limitations';
    $lines[] = 'No utility/company outage attribution is inferred because the outage schema has no utility dimension.';
    $lines[] = 'The report does not fabricate critical-facility impacts, injuries, shelter population, damage, costs, or restoration estimates.';
    $lines[] = 'Source freshness and coverage can vary by snapshot; inspect the source-coverage note and JSON snapshot export for evidence.';
    $lines[] = 'All displayed timestamps are rendered as Eastern Time unless a source explicitly records UTC/Zulu.';

    $lines[] = '';
    $lines[] = 'Appendix C — Snapshot index';
    foreach ($snapshots as $snapshot) {
        $summary = json_decode((string) $snapshot['summary_json'], true) ?: [];
        $lines[] = sprintf('%s ET | %s | county out %s | alerts %s | roads %s | flood gauges %s | FAA %s',
            $snapshot['captured_at'], $snapshot['trigger_type'], number_format((int) ($summary['customers_out'] ?? 0)),
            $summary['active_alerts'] ?? '—', $summary['road_closures'] ?? '—', $summary['flood_stage_gauges'] ?? '—', $summary['airports_impacted'] ?? '—');
    }

    $lines[] = '';
    $lines[] = 'Appendix D — Event comments and images';
    if ($comments) {
        foreach ($comments as $comment) $lines[] = sprintf('%s | %s', event_comment_time((string) $comment['created_at']), $comment['comment_text'] ?: '[Image attachment]');
        $lines[] = count($reportMedia) . ' JPEG image attachment(s) are embedded on subsequent report pages.';
    } else {
        $lines[] = 'No event comments or image attachments were recorded.';
    }

    $lines[] = '';
    $lines[] = 'Appendix E — Operational timeline';
    if ($timeline) {
        foreach ($timeline as $entry) {
            $lines[] = sprintf('%s ET | %s | %s%s', $entry['occurred_at'], $entry['category'], $entry['title'], $entry['details'] ? ' — ' . $entry['details'] : '');
        }
    } else {
        $lines[] = 'No manual operational timeline entries were recorded for this event.';
    }

    $filename = 'chesapeake-event-' . $eventId . '-' . $template . '-report.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo event_pdf($lines, $series, $peakCounties ?? [], $reportMedia ?? []);
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unable to generate event report: ' . $e->getMessage();
}
