<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
$configFile = dirname(__DIR__) . '/config.php';
if (!is_file($configFile)) { http_response_code(500); echo json_encode(['error'=>'Missing config.php']); exit; }
$c = require $configFile; date_default_timezone_set($c['timezone'] ?? 'America/New_York');
function tableExists(PDO $db,string $t):bool { $s=$db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");$s->execute([$t]);return (bool)$s->fetchColumn(); }
function columns(PDO $db,string $t):array { $s=$db->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=?");$s->execute([$t]);return array_column($s->fetchAll(PDO::FETCH_ASSOC),'column_name'); }
function firstTable(PDO $db,array $names):?string { foreach($names as $n) if(tableExists($db,$n)) return $n; return null; }
function safeQuery(PDO $db,string $sql,array $p=[]):array { try{$s=$db->prepare($sql);$s->execute($p);return $s->fetchAll(PDO::FETCH_ASSOC);}catch(Throwable $e){return [];} }
try {
$db=new PDO($c['dsn'],$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$out=[];
// County outage (Anne Arundel current + 24h trend)
if(tableExists($db,'md_power_outages_county')){
 $out['county_outage']=safeQuery($db,"SELECT AREA area,outages,customers,percent_out,dt_stamp observed_at FROM md_power_outages_county WHERE LOWER(AREA) IN ('anne arundel','anne arundel county') ORDER BY dt_stamp DESC LIMIT 1")[0]??null;
 $out['outage_trend']=safeQuery($db,"SELECT DATE_FORMAT(dt_stamp,'%Y-%m-%d %H:%i:00') t,MAX(outages) value FROM md_power_outages_county WHERE LOWER(AREA) IN ('anne arundel','anne arundel county') AND dt_stamp>=NOW()-INTERVAL 24 HOUR GROUP BY DATE_FORMAT(dt_stamp,'%Y-%m-%d %H:%i:00') ORDER BY t");
}
// ZIP outage feed
$zt=firstTable($db,['md_power_outages_zip','md_power_outages_zipcode','power_outages_zip']);
if($zt){$z=columns($db,$zt);$zip=in_array('zip_code',$z)?'zip_code':(in_array('zipcode',$z)?'zipcode':'zip');$obs=in_array('dt_stamp',$z)?'dt_stamp':(in_array('observed_at',$z)?'observed_at':'ingest_time');$out['zip_outages']=safeQuery($db,"SELECT $zip zip_code,COALESCE(outages,0) outages,COALESCE(customers,0) customers,COALESCE(percent_out,0) percent_out,$obs observed_at FROM $zt WHERE $zip LIKE '21%' ORDER BY outages DESC LIMIT 100");}
// NWS alerts
$at=firstTable($db,['weather_alerts','nws_alerts','nws_weather_alerts']);
if($at){$a=columns($db,$at);$event=in_array('event',$a)?'event':(in_array('event_type',$a)?'event_type':'headline');$headline=in_array('headline',$a)?'headline':$event;$desc=in_array('description',$a)?'description':(in_array('alert_text',$a)?'alert_text':"''");$ends=in_array('ends',$a)?'ends':(in_array('expires',$a)?'expires':(in_array('expires_at',$a)?'expires_at':'NULL'));$area=in_array('area_desc',$a)?'area_desc':(in_array('areas',$a)?'areas':"''");$severity=in_array('severity',$a)?'severity':"'Unknown'";$out['alerts']=safeQuery($db,"SELECT $event event,$headline headline,$desc description,$severity severity,$ends expires,$area area FROM $at WHERE ($ends IS NULL OR $ends='0000-00-00 00:00:00' OR $ends>=NOW()) AND LOWER($area) LIKE '%anne arundel%' ORDER BY CASE $severity WHEN 'Extreme' THEN 1 WHEN 'Severe' THEN 2 WHEN 'Moderate' THEN 3 ELSE 4 END LIMIT 25");}
// METAR and airport reference
if(tableExists($db,'aviation_metar')){$out['metars']=safeQuery($db,"SELECT m.station_id,COALESCE(r.facility_name,m.station_id) airport_name,m.obs_time,m.raw_observation,m.temp_c,m.dewpoint_c,m.wind_dir_degrees,m.wind_speed_kt,m.wind_gust_kt,m.visibility_statute_mi,m.altim_in_hg,m.flight_category,r.latitude,r.longitude FROM aviation_metar m LEFT JOIN aviation_airports r ON r.icao_id=m.station_id INNER JOIN (SELECT station_id,MAX(obs_time) mx FROM aviation_metar WHERE station_id IN ('KBWI','KMTN','KANP','KNAK','KDCA','KIAD') GROUP BY station_id)x ON x.station_id=m.station_id AND x.mx=m.obs_time ORDER BY FIELD(m.station_id,'KBWI','KMTN','KANP','KNAK','KDCA','KIAD')");}
// FAA current advisories
$ft=firstTable($db,['faa_airport_current_status','faa_airport_advisories']);
if($ft){$f=columns($db,$ft);if(in_array('active',$f)){$out['faa']=safeQuery($db,"SELECT airport_code,COALESCE(event_type,status_type,'Advisory') event_type,reason,COALESCE(ground_stop_end_utc,faa_end_time) end_time,last_seen_at FROM $ft WHERE active=1 ORDER BY last_seen_at DESC LIMIT 20");}else{$out['faa']=safeQuery($db,"SELECT airport_code,event_type,reason,faa_end_time end_time,received_at last_seen_at FROM $ft WHERE COALESCE(observed_active,1)=1 ORDER BY received_at DESC LIMIT 20");}}
// County news
if(tableExists($db,'aa_county_news')){$out['news']=safeQuery($db,"SELECT title,article_url,published_date,department,LEFT(article_text,400) summary FROM aa_county_news ORDER BY COALESCE(published_date,DATE(last_seen)) DESC,last_seen DESC LIMIT 12");}
// Road closures - schema adaptive common names
$rt=firstTable($db,['md_sha_road_closures','road_closures','md_road_closures']);
if($rt){$r=columns($db,$rt);$title=in_array('title',$r)?'title':(in_array('road_name',$r)?'road_name':'description');$desc=in_array('description',$r)?'description':$title;$lat=in_array('latitude',$r)?'latitude':'NULL';$lon=in_array('longitude',$r)?'longitude':'NULL';$updated=in_array('updated_at',$r)?'updated_at':(in_array('last_updated',$r)?'last_updated':'NULL');$out['roads']=safeQuery($db,"SELECT $title title,$desc description,$lat latitude,$lon longitude,$updated updated_at FROM $rt ORDER BY $updated DESC LIMIT 30");}

// Anne Arundel County Public Schools (AACPS) operational status
$st=firstTable($db,['aacps_school_status','aa_county_public_schools_status','aacps_status']);
if($st){
 $sc=columns($db,$st);
 $status=in_array('status',$sc)?'status':(in_array('operational_status',$sc)?'operational_status':(in_array('school_status',$sc)?'school_status':"'Unknown'"));
 $message=in_array('message',$sc)?'message':(in_array('description',$sc)?'description':(in_array('details',$sc)?'details':"''"));
 $updated=in_array('updated_at',$sc)?'updated_at':(in_array('last_updated',$sc)?'last_updated':(in_array('observed_at',$sc)?'observed_at':'NULL'));
 $scope=in_array('school_name',$sc)?'school_name':(in_array('scope',$sc)?'scope':"'AACPS Systemwide'");
 $out['aacps_status']=safeQuery($db,"SELECT $scope scope,$status status,$message message,$updated updated_at FROM $st ORDER BY $updated DESC LIMIT 10");
}
$out['meta']=['generated_at'=>date(DATE_ATOM),'refresh_seconds'=>(int)($c['refresh_seconds']??60),'version'=>'5.0.1'];
echo json_encode($out,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e){http_response_code(500);echo json_encode(['error'=>'Database/API error','detail'=>$e->getMessage()]);}
