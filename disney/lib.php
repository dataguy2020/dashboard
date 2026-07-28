<?php
declare(strict_types=1);

function app_config(): array
{
    static $config;
    if ($config !== null) return $config;
    $path = __DIR__ . '/config.php';
    if (!is_file($path)) {
        http_response_code(500);
        throw new RuntimeException('Missing config.php. Copy config.example.php to config.php and update database credentials.');
    }
    $config = require $path;
    date_default_timezone_set($config['app']['timezone'] ?? 'America/New_York');
    return $config;
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $db = app_config()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], $db['port'], $db['database'], $db['charset'] ?? 'utf8mb4');
    $pdo = new PDO($dsn, $db['username'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function clamp_int(mixed $value, int $min, int $max, int $default): int
{
    if (!is_numeric($value)) return $default;
    return max($min, min($max, (int)$value));
}

function allowed_period(string $period): string
{
    return in_array($period, ['hourly','daily','weekly','monthly','yearly'], true) ? $period : 'daily';
}

function sql_period_config(string $period): array
{
    return match ($period) {
        'hourly' => ['table'=>'disney_wait_hourly','bucket'=>'bucket_start','label'=>'%b %e %l %p'],
        'weekly' => ['table'=>'disney_wait_weekly','bucket'=>'week_start','label'=>'Week of %b %e'],
        'monthly' => ['table'=>'disney_wait_monthly','bucket'=>'month_start','label'=>'%b %Y'],
        'yearly' => ['table'=>'disney_wait_yearly','bucket'=>'year_number','label'=>'%Y'],
        default => ['table'=>'disney_wait_daily','bucket'=>'bucket_date','label'=>'%b %e'],
    };
}

function table_exists(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) return $cache[$table];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
    $stmt->execute(['t'=>$table]);
    return $cache[$table] = ((int)$stmt->fetchColumn() > 0);
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = "$table.$column";
    if (array_key_exists($key, $cache)) return $cache[$key];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
    $stmt->execute(['t'=>$table,'c'=>$column]);
    return $cache[$key] = ((int)$stmt->fetchColumn() > 0);
}

function schedule_time_part(mixed $value): ?string
{
    if ($value === null || $value === '') return null;
    $text = trim((string)$value);
    if (preg_match('/(\d{1,2}:\d{2}(?::\d{2})?)/', $text, $m)) return $m[1];
    return null;
}

function park_schedule_windows(PDO $pdo, DateTimeImmutable $fromUtc, DateTimeImmutable $toUtc, ?string $parkId = null): array
{
    if (!table_exists($pdo, 'disney_park_schedules')) return [];
    $localZone = new DateTimeZone(app_config()['app']['timezone'] ?? 'America/New_York');
    $fromDate = $fromUtc->setTimezone($localZone)->modify('-1 day')->format('Y-m-d');
    $toDate = $toUtc->setTimezone($localZone)->modify('+1 day')->format('Y-m-d');
    $sql = "SELECT park_entity_id,MAX(park_name) park_name,schedule_date,schedule_type,opening_time,closing_time,description FROM disney_park_schedules WHERE schedule_date BETWEEN :from_date AND :to_date";
    $params = ['from_date'=>$fromDate,'to_date'=>$toDate];
    if ($parkId !== null && $parkId !== '') { $sql .= ' AND park_entity_id=:park_id'; $params['park_id']=$parkId; }
    $sql .= ' GROUP BY park_entity_id,schedule_date,schedule_type,opening_time,closing_time,description ORDER BY schedule_date,park_entity_id';
    $stmt=$pdo->prepare($sql);$stmt->execute($params);
    $groups=[];
    foreach($stmt->fetchAll() as $row){
        $type=strtoupper((string)($row['schedule_type']??''));
        if(str_contains($type,'CLOSED') || str_contains($type,'REFURB')) continue;
        $open=schedule_time_part($row['opening_time']??null);$close=schedule_time_part($row['closing_time']??null);
        if(!$open||!$close) continue;
        $key=$row['park_entity_id'].'|'.$row['schedule_date'];
        $openLocal=new DateTimeImmutable($row['schedule_date'].' '.$open,$localZone);
        $closeLocal=new DateTimeImmutable($row['schedule_date'].' '.$close,$localZone);
        if($closeLocal <= $openLocal) $closeLocal=$closeLocal->modify('+1 day');
        if(!isset($groups[$key])) $groups[$key]=['park_entity_id'=>$row['park_entity_id'],'park_name'=>$row['park_name'],'schedule_date'=>$row['schedule_date'],'open_local'=>$openLocal,'close_local'=>$closeLocal,'types'=>[]];
        if($openLocal < $groups[$key]['open_local']) $groups[$key]['open_local']=$openLocal;
        if($closeLocal > $groups[$key]['close_local']) $groups[$key]['close_local']=$closeLocal;
        if($type!=='') $groups[$key]['types'][$type]=true;
    }
    $windows=[];
    foreach($groups as $g){
        $g['open_utc']=$g['open_local']->setTimezone(new DateTimeZone('UTC'));
        $g['close_utc']=$g['close_local']->setTimezone(new DateTimeZone('UTC'));
        $g['schedule_types']=array_keys($g['types']);unset($g['types']);
        $windows[]=$g;
    }
    return $windows;
}

function current_park_schedule_map(PDO $pdo): array
{
    $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
    $windows=park_schedule_windows($pdo,$now->modify('-1 day'),$now->modify('+14 days'));
    $map=[];
    foreach($windows as $w){
        $id=$w['park_entity_id'];
        if(!isset($map[$id])) $map[$id]=['is_open'=>false,'schedule_known'=>true,'today_open'=>null,'today_close'=>null,'next_open'=>null,'next_close'=>null];
        if($now >= $w['open_utc'] && $now < $w['close_utc']){
            $map[$id]['is_open']=true;$map[$id]['today_open']=$w['open_local']->format('Y-m-d H:i:s');$map[$id]['today_close']=$w['close_local']->format('Y-m-d H:i:s');
        } elseif($w['open_utc']>$now && ($map[$id]['next_open']===null || $w['open_utc']->format('U') < (new DateTimeImmutable($map[$id]['next_open'],new DateTimeZone('UTC')))->format('U'))){
            $map[$id]['next_open']=$w['open_utc']->format('Y-m-d H:i:s');$map[$id]['next_close']=$w['close_utc']->format('Y-m-d H:i:s');
        }
        $localToday=(new DateTimeImmutable('now',new DateTimeZone(app_config()['app']['timezone']??'America/New_York')))->format('Y-m-d');
        if($w['schedule_date']===$localToday){$map[$id]['today_open']=$w['open_local']->format('Y-m-d H:i:s');$map[$id]['today_close']=$w['close_local']->format('Y-m-d H:i:s');}
    }
    return $map;
}

function history_window_join(array $windows, string $historyAlias='h'): array
{
    if(!$windows) return ['sql'=>'','params'=>[]];
    $parts=[];$params=[];
    foreach($windows as $i=>$w){
        $parts[]="SELECT :park_$i park_entity_id, :open_$i open_utc, :close_$i close_utc, :date_$i schedule_date, :offset_$i offset_minutes";
        $params["park_$i"]=$w['park_entity_id'];$params["open_$i"]=$w['open_utc']->format('Y-m-d H:i:s');$params["close_$i"]=$w['close_utc']->format('Y-m-d H:i:s');$params["date_$i"]=$w['schedule_date'];$params["offset_$i"]=(int)(($w['open_local']->getOffset())/60);
    }
    return ['sql'=>' INNER JOIN ('.implode(' UNION ALL ',$parts).") sw ON sw.park_entity_id=$historyAlias.park_entity_id AND $historyAlias.source_polled_at>=sw.open_utc AND $historyAlias.source_polled_at<sw.close_utc ",'params'=>$params];
}

function timestamp_in_schedule(string $utcTimestamp, string $parkId, array $windows): bool
{
    $ts=strtotime($utcTimestamp.' UTC');
    foreach($windows as $w){if($w['park_entity_id']===$parkId && $ts >= (int)$w['open_utc']->format('U') && $ts < (int)$w['close_utc']->format('U')) return true;}
    return false;
}
