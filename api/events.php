<?php
declare(strict_types=1);

require __DIR__ . '/../config.php';

function event_body(): array
{
    $raw = (string) file_get_contents('php://input');
    if ($raw === '' && PHP_SAPI === 'cli') $raw = (string) stream_get_contents(STDIN);
    $body = json_decode($raw, true);
    return is_array($body) ? $body : [];
}

function event_supported_sources(): array
{
    return ['outages', 'weather', 'roads', 'rivers', 'aviation', 'gas', 'news'];
}

function event_selected_sources(?string $json): array
{
    $selected = json_decode((string) $json, true);
    if (!is_array($selected) || !$selected) return event_supported_sources();
    return array_values(array_intersect(event_supported_sources(), array_map('strval', $selected)));
}

function event_current_payload(PDO $pdo, array $selectedSources = []): array
{
    $county = $pdo->query("SELECT c.AREA area,c.outages,c.customers,c.percent_out,c.dt_stamp FROM md_power_outages_county c JOIN (SELECT AREA,MAX(dt_stamp) t FROM md_power_outages_county GROUP BY AREA) x ON x.AREA=c.AREA AND x.t=c.dt_stamp ORDER BY c.AREA")->fetchAll();
    $alerts = $pdo->query("SELECT alert_id,EVENT event,headline,severity,certainty,urgency,area_desc,effective,onset,expires,sent,STATUS status,instruction,last_seen_at,ends FROM weather_alerts WHERE (STATUS IS NULL OR UPPER(STATUS) NOT IN ('CANCELLED','EXPIRED')) AND (expires IS NULL OR expires>=UTC_TIMESTAMP()) AND (ends IS NULL OR ends>=UTC_TIMESTAMP()) ORDER BY COALESCE(onset,effective,sent) DESC LIMIT 200")->fetchAll();
    $roads = $pdo->query("SELECT rc_guid,road_name,closure_type,closure_summary,jurisdiction,zipcode,direction,lanes,latitude,longitude,closure_start_utc,closure_end_utc,last_seen_at,source_polled_at FROM md_road_closures_current WHERE current_status='ACTIVE' ORDER BY source_polled_at DESC LIMIT 500")->fetchAll();
    $rivers = $pdo->query("SELECT g.gauge_id,g.gauge_name,g.station_name,g.waterbody_name,g.county_name,g.latitude,g.longitude,c.observed_at,c.stage_value,c.flow_value,c.forecast_at,c.forecast_stage,c.forecast_flow,c.flood_category,c.trend,c.source_polled_at FROM nwps_gauges g LEFT JOIN nwps_stageflow_current c ON c.gauge_id=g.gauge_id WHERE g.state_code='MD' AND g.active=1 AND g.active_flag=1 ORDER BY g.station_name")->fetchAll();
    $metar = $pdo->query("SELECT m.station_id,m.obs_time,m.raw_observation,m.temp_c,m.dewpoint_c,m.wind_dir_degrees,m.wind_speed_kt,m.wind_gust_kt,m.visibility_statute_mi,m.altim_in_hg,m.flight_category,a.faa_id,a.airport_name,a.city,a.state,a.county,a.latitude,a.longitude FROM aviation_metar m JOIN (SELECT station_id,MAX(obs_time) t FROM aviation_metar GROUP BY station_id) x ON x.station_id=m.station_id AND x.t=m.obs_time LEFT JOIN airport_reference a ON a.station_id=m.station_id OR a.faa_id=m.station_id OR CONCAT('K',a.faa_id)=m.station_id ORDER BY m.station_id LIMIT 200")->fetchAll();
    $faa = $pdo->query("SELECT airport_code,event_type,reason,avg_delay,max_delay,faa_start_time,faa_end_time,ground_stop_start_utc,ground_stop_end_utc,impacting_condition,faa_comments,last_seen_at FROM faa_airport_current_status WHERE active=1 ORDER BY last_seen_at DESC LIMIT 200")->fetchAll();
    $gas = $pdo->query("SELECT price_date,regular,mid_grade,premium,diesel,SOURCE source,loaded_at FROM usa_state_gas_prices WHERE state_code='MD' OR state_name='Maryland' ORDER BY price_date DESC LIMIT 1")->fetch() ?: null;
    $newsQuery = $pdo->prepare("SELECT url_hash,article_url,title,published_date,department,article_text,source,first_seen,last_seen FROM aa_county_news WHERE published_date IS NULL OR published_date<=? ORDER BY COALESCE(published_date,DATE(first_seen)) DESC,last_seen DESC LIMIT 200");
    $newsQuery->execute([date('Y-m-d')]);
    $news = $newsQuery->fetchAll();
    $zips = $pdo->query("SELECT zip_code,outages,customers,percent_out,observed_at,last_seen_at FROM md_power_outages_zip_current WHERE zip_code REGEXP 0x5e5b302d395d7b357d24 ORDER BY zip_code LIMIT 500")->fetchAll();
    $selectedSources = $selectedSources ?: event_supported_sources();
    if (!in_array('outages', $selectedSources, true)) { $county = []; $zips = []; }
    if (!in_array('weather', $selectedSources, true)) $alerts = [];
    if (!in_array('roads', $selectedSources, true)) $roads = [];
    if (!in_array('rivers', $selectedSources, true)) $rivers = [];
    if (!in_array('aviation', $selectedSources, true)) { $metar = []; $faa = []; }
    if (!in_array('gas', $selectedSources, true)) $gas = null;
    if (!in_array('news', $selectedSources, true)) $news = [];
    $customersOut = array_sum(array_map(static fn(array $r): int => (int) $r['outages'], $county));
    $customers = array_sum(array_map(static fn(array $r): int => (int) $r['customers'], $county));

    return compact('county', 'alerts', 'roads', 'rivers', 'metar', 'faa', 'gas', 'news', 'zips') + [
        'selected_sources' => $selectedSources,
        'summary' => [
            'active_alerts' => count($alerts), 'customers_out' => $customersOut,
            'customers_represented' => $customers, 'road_closures' => count($roads),
            'flood_stage_gauges' => count(array_filter($rivers, static fn(array $r): bool => in_array(strtoupper((string) $r['flood_category']), ['MINOR', 'MODERATE', 'MAJOR'], true))),
            'airports_impacted' => count(array_unique(array_column($faa, 'airport_code'))),
        ],
    ];
}

function event_capture(PDO $pdo, int $eventId, string $trigger): array
{
    $config = $pdo->prepare('SELECT source_selection_json FROM operations_events WHERE event_id=?');
    $config->execute([$eventId]);
    $payload = event_current_payload($pdo, event_selected_sources((string) $config->fetchColumn()));
    $capturedAt = date('Y-m-d H:i:s');
    $summary = $payload['summary'] + ['captured_at' => $capturedAt];
    $insert = $pdo->prepare('INSERT INTO operations_event_snapshots (event_id,captured_at,trigger_type,summary_json,payload_json) VALUES (?,?,?,?,?)');
    $insert->execute([$eventId, $capturedAt, $trigger, json_encode($summary, JSON_THROW_ON_ERROR), json_encode($payload, JSON_THROW_ON_ERROR)]);
    return ['snapshot_id' => (int) $pdo->lastInsertId(), 'captured_at' => $capturedAt, 'summary' => $summary];
}


function event_uploaded_images(PDO $pdo, int $eventId, int $commentId): array
{
    $files = $_FILES['images'] ?? null;
    if (!is_array($files) || !is_array($files['name'] ?? null)) return [];
    $count = count($files['name']);
    if ($count > 5) throw new RuntimeException('Attach no more than five images to one comment.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $directory = __DIR__ . '/../storage/event-media';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) throw new RuntimeException('Event image storage is unavailable.');
    $insert = $pdo->prepare('INSERT INTO operations_event_media (event_id,comment_id,stored_name,original_name,mime_type,width,height,size_bytes) VALUES (?,?,?,?,?,?,?,?)');
    $media = [];
    for ($i = 0; $i < $count; $i++) {
        $error = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('One image could not be uploaded.');
        $tmp = (string) ($files['tmp_name'][$i] ?? '');
        $size = (int) ($files['size'][$i] ?? 0);
        if ($size < 1 || $size > 10 * 1024 * 1024) throw new RuntimeException('Each image must be 10 MB or smaller.');
        $mime = $finfo->file($tmp);
        $image = @getimagesize($tmp);
        if ($mime !== 'image/jpeg' || !is_array($image) || ($image[2] ?? null) !== IMAGETYPE_JPEG) throw new RuntimeException('Images must be JPEG files so they can be included in the PDF report.');
        $width = (int) ($image[0] ?? 0); $height = (int) ($image[1] ?? 0);
        if ($width < 1 || $height < 1 || $width > 12000 || $height > 12000) throw new RuntimeException('Image dimensions are not supported.');
        $stored = bin2hex(random_bytes(20)) . '.jpg';
        if (!move_uploaded_file($tmp, $directory . '/' . $stored)) throw new RuntimeException('Unable to store the event image.');
        $original = basename((string) ($files['name'][$i] ?? 'event-image.jpg'));
        $insert->execute([$eventId, $commentId, $stored, mb_substr($original, 0, 255), $mime, $width, $height, $size]);
        $media[] = ['media_id' => (int) $pdo->lastInsertId(), 'original_name' => $original, 'width' => $width, 'height' => $height];
    }
    return $media;
}

function event_comment_rows(PDO $pdo, int $eventId): array
{
    $q = $pdo->prepare('SELECT comment_id,event_id,comment_text,created_at FROM operations_event_comments WHERE event_id=? ORDER BY created_at,comment_id');
    $q->execute([$eventId]); $comments = $q->fetchAll();
    $q = $pdo->prepare('SELECT media_id,comment_id,original_name,mime_type,width,height,size_bytes,uploaded_at FROM operations_event_media WHERE event_id=? ORDER BY uploaded_at,media_id');
    $q->execute([$eventId]); $byComment = [];
    foreach ($q->fetchAll() as $media) $byComment[(int) $media['comment_id']][] = $media;
    foreach ($comments as &$comment) $comment['media'] = $byComment[(int) $comment['comment_id']] ?? [];
    return $comments;
}

if (!defined('EVENTS_LIBRARY_ONLY')) safe_endpoint(function (): array {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'] ?? getenv('REQUEST_METHOD') ?: 'GET';
    $action = (string) ($_GET['action'] ?? 'list');
    $body = $method === 'POST' ? ($_POST ?: event_body()) : [];
    $action = (string) ($body['action'] ?? $action);

    if ($action === 'list') {
        $events = $pdo->query("SELECT e.event_id,e.event_name,e.incident_reference,e.event_description,e.objectives,e.operational_period,e.lead_agency,e.geographic_scope,e.event_tags,e.source_selection_json,e.report_sections_json,e.trigger_config_json,e.capture_interval_minutes,e.status,e.started_at,e.ended_at,e.retention_until,e.archived_at,e.created_at,e.updated_at,COUNT(s.snapshot_id) snapshot_count,MAX(s.captured_at) last_capture_at FROM operations_events e LEFT JOIN operations_event_snapshots s ON s.event_id=e.event_id GROUP BY e.event_id ORDER BY e.status='ACTIVE' DESC,e.started_at DESC LIMIT 100")->fetchAll();
        return ['events' => $events];
    }
    if ($action === "timeline") { $eventId=(int)($_GET["event_id"]??0); $q=$pdo->prepare("SELECT timeline_id,event_id,occurred_at,category,title,details,source_url FROM operations_event_timeline WHERE event_id=? ORDER BY occurred_at,timeline_id"); $q->execute([$eventId]); return ["timeline"=>$q->fetchAll()]; }
    if ($action === 'comments') {
        $eventId = (int) ($_GET['event_id'] ?? 0);
        if ($eventId < 1) throw new RuntimeException('A valid event_id is required.');
        return ['comments' => event_comment_rows($pdo, $eventId)];
    }
    if ($action === 'snapshots') {
        $eventId = (int) ($_GET['event_id'] ?? 0);
        $q = $pdo->prepare('SELECT snapshot_id,event_id,captured_at,trigger_type,summary_json FROM operations_event_snapshots WHERE event_id=? ORDER BY captured_at DESC LIMIT 500');
        $q->execute([$eventId]);
        $snapshots = $q->fetchAll();
        foreach ($snapshots as &$snapshot) $snapshot['summary'] = json_decode((string) $snapshot['summary_json'], true);
        return ['snapshots' => $snapshots];
    }
    if ($action === 'snapshot') {
        $snapshotId = (int) ($_GET['snapshot_id'] ?? 0);
        $q = $pdo->prepare('SELECT snapshot_id,event_id,captured_at,trigger_type,summary_json,payload_json FROM operations_event_snapshots WHERE snapshot_id=?');
        $q->execute([$snapshotId]);
        $snapshot = $q->fetch();
        if (!$snapshot) throw new RuntimeException('Event snapshot not found.');
        return ['snapshot' => ['snapshot_id' => (int) $snapshot['snapshot_id'], 'event_id' => (int) $snapshot['event_id'], 'captured_at' => $snapshot['captured_at'], 'trigger_type' => $snapshot['trigger_type'], 'summary' => json_decode((string) $snapshot['summary_json'], true), 'payload' => json_decode((string) $snapshot['payload_json'], true)]];
    }
    if ($action === 'annotations') {
        $snapshotId = (int) ($_GET['snapshot_id'] ?? 0);
        $q = $pdo->prepare('SELECT annotation_id,snapshot_id,annotation_text,created_at FROM operations_event_snapshot_annotations WHERE snapshot_id=? ORDER BY created_at,annotation_id');
        $q->execute([$snapshotId]); return ['annotations' => $q->fetchAll()];
    }
    if ($action === 'compare') {
        $before = (int) ($_GET['before_snapshot_id'] ?? 0); $after = (int) ($_GET['after_snapshot_id'] ?? 0);
        $q = $pdo->prepare('SELECT snapshot_id,event_id,captured_at,summary_json FROM operations_event_snapshots WHERE snapshot_id IN (?,?)');
        $q->execute([$before, $after]); $rows = $q->fetchAll();
        if (count($rows) !== 2 || (int) $rows[0]['event_id'] !== (int) $rows[1]['event_id']) throw new RuntimeException('Choose two snapshots from the same event.');
        $byId = []; foreach ($rows as $row) $byId[(int) $row['snapshot_id']] = $row;
        $a = json_decode((string) $byId[$before]['summary_json'], true) ?: []; $b = json_decode((string) $byId[$after]['summary_json'], true) ?: [];
        $metrics = ['customers_out','active_alerts','road_closures','flood_stage_gauges','airports_impacted']; $changes = [];
        foreach ($metrics as $metric) $changes[$metric] = ['before' => $a[$metric] ?? null, 'after' => $b[$metric] ?? null, 'change' => is_numeric($a[$metric] ?? null) && is_numeric($b[$metric] ?? null) ? (int) $b[$metric] - (int) $a[$metric] : null];
        return ['before' => ['snapshot_id' => $before, 'captured_at' => $byId[$before]['captured_at']], 'after' => ['snapshot_id' => $after, 'captured_at' => $byId[$after]['captured_at']], 'changes' => $changes];
    }
    if ($action === 'checklist') {
        $eventId = (int) ($_GET['event_id'] ?? 0);
        $q = $pdo->prepare('SELECT checklist_key,is_complete,completed_at FROM operations_event_checklist WHERE event_id=? ORDER BY checklist_key');
        $q->execute([$eventId]); return ['checklist' => $q->fetchAll()];
    }
    if ($method !== 'POST') throw new RuntimeException('This action requires POST.');
    if ($action === 'start') {
        $name = trim((string) ($body['event_name'] ?? ''));
        $description = trim((string) ($body['event_description'] ?? ''));
        $captureInterval = (int) ($body['capture_interval_minutes'] ?? 15);
        if ($captureInterval < 5 || $captureInterval > 240) throw new RuntimeException('Capture interval must be between 5 and 240 minutes.');
        if ($name === '' || mb_strlen($name) > 160 || mb_strlen($description) > 4000) throw new RuntimeException('Provide an event name of 160 characters or fewer.');
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare("INSERT INTO operations_events (event_name,event_description,incident_reference,objectives,operational_period,lead_agency,geographic_scope,event_tags,source_selection_json,capture_interval_minutes,status,started_at) VALUES (?,?,?,?,?,?,?,?,?,?, 'ACTIVE',?)");
            $sources = event_selected_sources(json_encode($body['selected_sources'] ?? event_supported_sources()));
            $q->execute([$name, $description ?: null, trim((string) ($body['incident_reference'] ?? '')) ?: null, trim((string) ($body['objectives'] ?? '')) ?: null, trim((string) ($body['operational_period'] ?? '')) ?: null, trim((string) ($body['lead_agency'] ?? '')) ?: null, trim((string) ($body['geographic_scope'] ?? '')) ?: null, trim((string) ($body['event_tags'] ?? '')) ?: null, json_encode($sources, JSON_THROW_ON_ERROR), $captureInterval, date('Y-m-d H:i:s')]);
            $eventId = (int) $pdo->lastInsertId();
            $capture = event_capture($pdo, $eventId, 'START');
            $pdo->commit();
            return ['event_id' => $eventId, 'capture' => $capture];
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }
    if ($action === "add_timeline") { $eventId=(int)($body["event_id"]??0); $title=trim((string)($body["title"]??"")); $category=strtoupper((string)($body["category"]??"OTHER")); $occurredAt=(string)($body["occurred_at"]??date("Y-m-d H:i:s")); $details=trim((string)($body["details"]??"")); $sourceUrl=trim((string)($body["source_url"]??"")); if($eventId<1||$title===""||!in_array($category,["DECLARATION","EOC","DECISION","PUBLIC_INFORMATION","RESTORATION","OBSERVATION","OTHER"],true)) throw new RuntimeException("Provide a valid timeline entry."); $q=$pdo->prepare("INSERT INTO operations_event_timeline (event_id,occurred_at,category,title,details,source_url) VALUES (?,?,?,?,?,?)"); $q->execute([$eventId,$occurredAt,$category,$title,$details?:null,$sourceUrl?:null]); return ["timeline_id"=>(int)$pdo->lastInsertId()]; }
    if ($action === 'update_context') {
        $eventId = (int) ($body['event_id'] ?? 0); if ($eventId < 1) throw new RuntimeException('A valid event_id is required.');
        $fields = ['incident_reference','objectives','operational_period','lead_agency','geographic_scope','event_tags','retention_until'];
        $values = []; foreach ($fields as $field) { $value = trim((string) ($body[$field] ?? '')); if (mb_strlen($value) > 4000) throw new RuntimeException('Event context is too long.'); $values[] = $value !== '' ? $value : null; }
        $values[] = $eventId;
        $pdo->prepare('UPDATE operations_events SET incident_reference=?,objectives=?,operational_period=?,lead_agency=?,geographic_scope=?,event_tags=?,retention_until=? WHERE event_id=?')->execute($values);
        return ['event_id' => $eventId];
    }
    if ($action === 'update_sources') {
        $eventId = (int) ($body['event_id'] ?? 0); $sources = event_selected_sources(json_encode($body['selected_sources'] ?? []));
        if ($eventId < 1 || !$sources) throw new RuntimeException('Select at least one source.');
        $pdo->prepare('UPDATE operations_events SET source_selection_json=? WHERE event_id=?')->execute([json_encode($sources, JSON_THROW_ON_ERROR), $eventId]);
        return ['event_id' => $eventId, 'selected_sources' => $sources];
    }
    if ($action === 'add_annotation') {
        $snapshotId = (int) ($body['snapshot_id'] ?? 0); $annotation = trim((string) ($body['annotation_text'] ?? ''));
        if ($snapshotId < 1 || $annotation === '' || mb_strlen($annotation) > 8000) throw new RuntimeException('Provide a snapshot annotation of 8,000 characters or fewer.');
        $q = $pdo->prepare('INSERT INTO operations_event_snapshot_annotations (snapshot_id,annotation_text) VALUES (?,?)'); $q->execute([$snapshotId, $annotation]); return ['annotation_id' => (int) $pdo->lastInsertId()];
    }
    if ($action === 'update_checklist') {
        $eventId = (int) ($body['event_id'] ?? 0); $key = (string) ($body['checklist_key'] ?? ''); $complete = !empty($body['is_complete']) ? 1 : 0;
        $allowed = ['start_end','scope','impacts','mitigation','timeline','report_review'];
        if ($eventId < 1 || !in_array($key, $allowed, true)) throw new RuntimeException('Invalid checklist item.');
        $q = $pdo->prepare('INSERT INTO operations_event_checklist (event_id,checklist_key,is_complete,completed_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE is_complete=VALUES(is_complete),completed_at=VALUES(completed_at)');
        $q->execute([$eventId, $key, $complete, $complete ? date('Y-m-d H:i:s') : null]); return ['event_id' => $eventId, 'checklist_key' => $key, 'is_complete' => $complete];
    }
    if ($action === 'archive') {
        $eventId = (int) ($body['event_id'] ?? 0); $q = $pdo->prepare("UPDATE operations_events SET archived_at=COALESCE(archived_at,UTC_TIMESTAMP()),status=IF(status='ACTIVE','CLOSED',status),ended_at=COALESCE(ended_at,UTC_TIMESTAMP()) WHERE event_id=?"); $q->execute([$eventId]); return ['event_id' => $eventId, 'archived' => true];
    }
    $eventId = (int) ($body['event_id'] ?? 0);
    $check = $pdo->prepare('SELECT status FROM operations_events WHERE event_id=?'); $check->execute([$eventId]);
    $event = $check->fetch();
    if (!$event) throw new RuntimeException('Event not found.');
    if ($action === 'add_comment') {
        $text = trim((string) ($body['comment_text'] ?? ''));
        if ($text === '' && empty($_FILES['images'])) throw new RuntimeException('Enter a comment or attach at least one image.');
        if (mb_strlen($text) > 8000) throw new RuntimeException('Comments must be 8,000 characters or fewer.');
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('INSERT INTO operations_event_comments (event_id,comment_text) VALUES (?,?)');
            $q->execute([$eventId, $text !== '' ? $text : null]);
            $commentId = (int) $pdo->lastInsertId();
            $media = event_uploaded_images($pdo, $eventId, $commentId);
            $pdo->commit();
            return ['comment_id' => $commentId, 'media' => $media];
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    if ($action === 'capture') {
        if ($event['status'] !== 'ACTIVE') throw new RuntimeException('Only active events can receive snapshots.');
        return ['capture' => event_capture($pdo, $eventId, strtoupper((string) ($body['trigger_type'] ?? 'MANUAL')) === 'AUTO' ? 'AUTO' : 'MANUAL')];
    }
    if ($action === 'update_interval') {
        if ($event['status'] !== 'ACTIVE') throw new RuntimeException('Only active events can change the capture interval.');
        $interval = (int) ($body['capture_interval_minutes'] ?? 15);
        if ($interval < 5 || $interval > 240) throw new RuntimeException('Capture interval must be between 5 and 240 minutes.');
        $q = $pdo->prepare('UPDATE operations_events SET capture_interval_minutes=? WHERE event_id=?');
        $q->execute([$interval, $eventId]);
        return ['event_id' => $eventId, 'capture_interval_minutes' => $interval];
    }
    if ($action === 'close') {
        $q = $pdo->prepare("UPDATE operations_events SET status='CLOSED',ended_at=? WHERE event_id=?"); $q->execute([date('Y-m-d H:i:s'), $eventId]);
        return ['event_id' => $eventId, 'status' => 'CLOSED'];
    }
    throw new RuntimeException('Unknown event action.');
});
