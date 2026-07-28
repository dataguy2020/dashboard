<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib.php';

try {
    $pdo = db();
    $action = $_GET['action'] ?? 'summary';

    if ($action === 'summary') {
        $summary = $pdo->query("SELECT COUNT(*) attraction_count, SUM(operating_status='OPERATING') operating_count, SUM(operating_status IN ('DOWN','TEMPORARILY_CLOSED')) down_count, SUM(operating_status IN ('CLOSED','REFURBISHMENT')) closed_count, ROUND(AVG(standby_wait_minutes),1) average_wait, MAX(standby_wait_minutes) longest_wait, MAX(source_polled_at) latest_poll FROM disney_live_current")->fetch();
        $parks = $pdo->query("SELECT p.park_entity_id,p.park_name,COUNT(c.entity_id) attraction_count,SUM(c.operating_status='OPERATING') operating_count,SUM(c.operating_status IN ('DOWN','TEMPORARILY_CLOSED')) down_count,ROUND(AVG(c.standby_wait_minutes),1) average_wait,MAX(c.standby_wait_minutes) longest_wait,MAX(c.source_polled_at) latest_poll FROM disney_parks p LEFT JOIN disney_live_current c ON c.park_entity_id=p.park_entity_id GROUP BY p.park_entity_id,p.park_name ORDER BY p.park_name")->fetchAll();
        foreach ($parks as &$p) {
            $total = max(1, (int)$p['attraction_count']);
            $availability = 100 * (int)$p['operating_count'] / $total;
            $waitPenalty = min(25, ((float)$p['average_wait'] / 120) * 25);
            $p['health_score'] = round(max(0, min(100, $availability - $waitPenalty + 15)));
            $p['crowd_level'] = min(10, max(1, (int)ceil(((float)$p['average_wait']) / 8)));
        }
        unset($p);
        $topWaits = $pdo->query("SELECT c.entity_id,c.park_entity_id,p.park_name,c.entity_name,c.operating_status,c.standby_wait_minutes,c.single_rider_wait_minutes,c.estimated_wait_minutes,c.source_polled_at FROM disney_live_current c LEFT JOIN disney_parks p ON p.park_entity_id=c.park_entity_id WHERE c.standby_wait_minutes IS NOT NULL ORDER BY c.standby_wait_minutes DESC LIMIT 10")->fetchAll();
        $total = max(1,(int)$summary['attraction_count']);
        $summary['health_score'] = round(max(0,min(100,100*(int)$summary['operating_count']/$total - min(25,((float)$summary['average_wait']/120)*25)+15)));
        $summary['crowd_level'] = min(10,max(1,(int)ceil(((float)$summary['average_wait'])/8)));
        json_response(['ok'=>true,'summary'=>$summary,'parks'=>$parks,'top_waits'=>$topWaits]);
    }

    if ($action === 'parks') {
        json_response(['ok'=>true,'parks'=>$pdo->query("SELECT park_entity_id,park_name,timezone_name,latitude,longitude,last_polled_at FROM disney_parks ORDER BY park_name")->fetchAll()]);
    }

    if ($action === 'attractions') {
        $park=trim((string)($_GET['park']??'')); $status=trim((string)($_GET['status']??'')); $search=trim((string)($_GET['search']??'')); $sort=(string)($_GET['sort']??'wait_desc'); $limit=clamp_int($_GET['limit']??500,1,1000,500);
        $where=[];$params=[];
        if($park!==''){ $where[]='c.park_entity_id=:park';$params['park']=$park; }
        if($status!==''){ $where[]='c.operating_status=:status';$params['status']=$status; }
        if($search!==''){ $where[]='c.entity_name LIKE :search';$params['search']='%'.$search.'%'; }
        $order=match($sort){'wait_asc'=>'c.standby_wait_minutes IS NULL,c.standby_wait_minutes ASC','name'=>'c.entity_name','status'=>'c.operating_status,c.entity_name',default=>'c.standby_wait_minutes IS NULL,c.standby_wait_minutes DESC'};
        $sqlWhere=$where?'WHERE '.implode(' AND ',$where):'';
        $stmt=$pdo->prepare("SELECT c.entity_id,c.park_entity_id,p.park_name,c.entity_name,c.entity_type,c.operating_status,c.standby_wait_minutes,c.single_rider_wait_minutes,c.return_start_time,c.return_end_time,c.return_state,c.boarding_group_state,c.current_group_start,c.current_group_end,c.estimated_wait_minutes,c.source_updated_at,c.source_polled_at FROM disney_live_current c LEFT JOIN disney_parks p ON p.park_entity_id=c.park_entity_id $sqlWhere ORDER BY $order LIMIT $limit");
        $stmt->execute($params); json_response(['ok'=>true,'attractions'=>$stmt->fetchAll()]);
    }

    if ($action === 'trend') {
        $entityId=trim((string)($_GET['entity_id']??''));$parkId=trim((string)($_GET['park_id']??''));$period=allowed_period((string)($_GET['period']??'daily'));$limit=clamp_int($_GET['limit']??60,5,500,60);$cfg=sql_period_config($period);
        $where=[];$params=[]; if($entityId!==''){$where[]='a.entity_id=:entity_id';$params['entity_id']=$entityId;} if($parkId!==''){$where[]='a.park_entity_id=:park_id';$params['park_id']=$parkId;} $sqlWhere=$where?'WHERE '.implode(' AND ',$where):'';
        $bucketExpr=$period==='yearly'?"CAST(a.{$cfg['bucket']} AS CHAR)":"DATE_FORMAT(a.{$cfg['bucket']}, '{$cfg['label']}')";
        $open=$period==='hourly'?"ROUND(100.0*SUM(a.open_samples)/NULLIF(SUM(a.sample_count),0),2)":"ROUND(AVG(a.open_percentage),2)";
        $down=$period==='hourly'?"SUM(a.downtime_samples)*5":"SUM(a.downtime_minutes)";
        $stmt=$pdo->prepare("SELECT $bucketExpr bucket_label,a.{$cfg['bucket']} bucket_value,ROUND(SUM(a.avg_wait_minutes*a.sample_count)/NULLIF(SUM(a.sample_count),0),2) avg_wait_minutes,MIN(a.min_wait_minutes) min_wait_minutes,MAX(a.max_wait_minutes) max_wait_minutes,$open open_percentage,$down downtime_minutes FROM {$cfg['table']} a $sqlWhere GROUP BY a.{$cfg['bucket']} ORDER BY a.{$cfg['bucket']} DESC LIMIT $limit");
        $stmt->execute($params); json_response(['ok'=>true,'period'=>$period,'trend'=>array_reverse($stmt->fetchAll())]);
    }

    if ($action === 'attraction_detail') {
        $id=trim((string)($_GET['entity_id']??'')); if($id==='') json_response(['ok'=>false,'error'=>'entity_id is required'],422);
        $stmt=$pdo->prepare("SELECT c.*,p.park_name FROM disney_live_current c LEFT JOIN disney_parks p ON p.park_entity_id=c.park_entity_id WHERE c.entity_id=:id");$stmt->execute(['id'=>$id]);$current=$stmt->fetch();
        $hours=clamp_int($_GET['hours']??24,1,720,24);$h=$pdo->prepare("SELECT source_polled_at,operating_status,standby_wait_minutes,single_rider_wait_minutes,estimated_wait_minutes FROM disney_live_history WHERE entity_id=:id AND source_polled_at>=UTC_TIMESTAMP()-INTERVAL $hours HOUR ORDER BY source_polled_at");$h->execute(['id'=>$id]);
        $stats=$pdo->prepare("SELECT ROUND(AVG(standby_wait_minutes),1) average_wait,MIN(standby_wait_minutes) minimum_wait,MAX(standby_wait_minutes) maximum_wait,ROUND(100*SUM(operating_status='OPERATING')/COUNT(*),1) operating_percentage,SUM(operating_status IN ('DOWN','TEMPORARILY_CLOSED','REFURBISHMENT')) downtime_samples FROM disney_live_history WHERE entity_id=:id AND source_polled_at>=UTC_TIMESTAMP()-INTERVAL 30 DAY");$stats->execute(['id'=>$id]);
        json_response(['ok'=>true,'current'=>$current,'history'=>$h->fetchAll(),'stats'=>$stats->fetch()]);
    }

    if ($action === 'changes') {
        $hours=clamp_int($_GET['hours']??6,1,168,6);$threshold=clamp_int($_GET['threshold']??10,1,120,10);$park=trim((string)($_GET['park']??''));
        $params=['threshold'=>$threshold];$parkSql=''; if($park!==''){$parkSql=' AND h.park_entity_id=:park';$params['park']=$park;}
        $sql="SELECT * FROM (SELECT h.entity_id,h.entity_name,h.park_entity_id,p.park_name,h.source_polled_at,h.operating_status,h.standby_wait_minutes,LAG(h.operating_status) OVER(PARTITION BY h.entity_id ORDER BY h.source_polled_at) previous_status,LAG(h.standby_wait_minutes) OVER(PARTITION BY h.entity_id ORDER BY h.source_polled_at) previous_wait FROM disney_live_history h LEFT JOIN disney_parks p ON p.park_entity_id=h.park_entity_id WHERE h.source_polled_at>=UTC_TIMESTAMP()-INTERVAL $hours HOUR $parkSql) x WHERE (previous_status IS NOT NULL AND previous_status<>operating_status) OR (previous_wait IS NOT NULL AND standby_wait_minutes IS NOT NULL AND ABS(standby_wait_minutes-previous_wait)>=:threshold) ORDER BY source_polled_at DESC LIMIT 250";
        try{$stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();}catch(Throwable){$rows=[];}
        json_response(['ok'=>true,'changes'=>$rows]);
    }

    if ($action === 'reliability') {
        $days=clamp_int($_GET['days']??30,1,365,30);$stmt=$pdo->query("SELECT h.entity_id,MAX(h.entity_name) entity_name,MAX(p.park_name) park_name,COUNT(*) samples,ROUND(100.0*SUM(h.operating_status='OPERATING')/COUNT(*),2) operating_percentage,ROUND(AVG(h.standby_wait_minutes),1) average_wait,SUM(h.operating_status IN ('DOWN','TEMPORARILY_CLOSED','REFURBISHMENT')) downtime_samples,ROUND(SUM(h.operating_status IN ('DOWN','TEMPORARILY_CLOSED','REFURBISHMENT'))*5/60,1) downtime_hours FROM disney_live_history h LEFT JOIN disney_parks p ON p.park_entity_id=h.park_entity_id WHERE h.source_polled_at>=UTC_TIMESTAMP()-INTERVAL $days DAY GROUP BY h.entity_id HAVING COUNT(*)>=3 ORDER BY operating_percentage,downtime_samples DESC,entity_name LIMIT 150");
        json_response(['ok'=>true,'days'=>$days,'reliability'=>$stmt->fetchAll()]);
    }

    if ($action === 'status_events') {
        $days=clamp_int($_GET['days']??14,1,365,14);$stmt=$pdo->query("SELECT e.status_event_id,e.entity_id,e.entity_name,p.park_name,e.status_value,e.event_started_at,e.event_ended_at,e.last_seen_at,e.is_active,TIMESTAMPDIFF(MINUTE,e.event_started_at,COALESCE(e.event_ended_at,e.last_seen_at)) duration_minutes FROM disney_status_events e LEFT JOIN disney_parks p ON p.park_entity_id=e.park_entity_id WHERE e.event_started_at>=UTC_TIMESTAMP()-INTERVAL $days DAY ORDER BY e.is_active DESC,e.event_started_at DESC LIMIT 250");json_response(['ok'=>true,'events'=>$stmt->fetchAll()]);
    }

    if ($action === 'schedules') {$days=clamp_int($_GET['days']??21,1,60,21);$stmt=$pdo->query("SELECT park_entity_id,park_name,schedule_type,schedule_date,opening_time,closing_time,description,source_polled_at FROM disney_park_schedules WHERE schedule_date BETWEEN CURDATE() AND CURDATE()+INTERVAL $days DAY ORDER BY schedule_date,park_name,opening_time");json_response(['ok'=>true,'schedules'=>$stmt->fetchAll()]);}

    if ($action === 'system_health') {
        $latest=$pdo->query("SELECT MAX(source_polled_at) latest_poll,COUNT(*) current_records FROM disney_live_current")->fetch();
        $history=$pdo->query("SELECT COUNT(*) records_24h,COUNT(DISTINCT entity_id) entities_24h,MIN(source_polled_at) first_record,MAX(source_polled_at) last_record FROM disney_live_history WHERE source_polled_at>=UTC_TIMESTAMP()-INTERVAL 24 HOUR")->fetch();
        $polls=$pdo->query("SELECT DATE_FORMAT(source_polled_at,'%H:00') bucket,COUNT(*) records FROM disney_live_history WHERE source_polled_at>=UTC_TIMESTAMP()-INTERVAL 24 HOUR GROUP BY DATE_FORMAT(source_polled_at,'%Y-%m-%d %H') ORDER BY MIN(source_polled_at)")->fetchAll();
        $tables=['disney_parks','disney_live_current','disney_live_history','disney_status_events','disney_park_schedules','disney_wait_hourly','disney_wait_daily','disney_wait_weekly','disney_wait_monthly','disney_wait_yearly','disney_wait_forecasts','disney_forecasts','disney_weather_current','disney_transportation_current'];
        $caps=[];foreach($tables as $t)$caps[]=['name'=>$t,'available'=>table_exists($pdo,$t)];
        json_response(['ok'=>true,'latest'=>$latest,'history'=>$history,'polls'=>$polls,'capabilities'=>$caps]);
    }
    json_response(['ok'=>false,'error'=>'Unknown action'],404);
} catch(Throwable $e){json_response(['ok'=>false,'error'=>$e->getMessage()],500);}
