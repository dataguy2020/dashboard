<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/alerts_data.php';
safe_endpoint(function (): array {
    $pdo = db();
    $latest = $pdo->query("SELECT MAX(observed_at) FROM md_power_outages_zip_current WHERE CHAR_LENGTH(zip_code)=5 AND zip_code NOT REGEXP '[^0-9]'")->fetchColumn();
    $outage = ['outages'=>0,'customers'=>0,'percent'=>null,'dt_stamp'=>$latest,'source'=>'zip'];
    if ($latest) {
        $s=$pdo->prepare("SELECT COALESCE(SUM(current_zip.outages),0) outages, COALESCE(SUM(current_zip.customers),0) customers FROM (SELECT zip_code, MAX(outages) outages, MAX(customers) customers FROM md_power_outages_zip_current WHERE CHAR_LENGTH(zip_code)=5 AND zip_code NOT REGEXP '[^0-9]' AND last_seen_at >= (SELECT MAX(last_seen_at) - INTERVAL 5 MINUTE FROM md_power_outages_zip_current) GROUP BY zip_code) current_zip");
        $s->execute(); $r=$s->fetch();
        $outage=['outages'=>(int)$r['outages'],'customers'=>(int)$r['customers'],'percent'=>(float)$r['customers']>0?(float)$r['outages']/(float)$r['customers']*100:null,'dt_stamp'=>$latest,'source'=>'zip'];
    }
    // Fall back to the valid county snapshot when ZIP customer coverage is absent.
    if ($outage['customers'] <= 0) {
        $countyLatest=$pdo->query("SELECT MAX(dt_stamp) FROM md_power_outages_county")->fetchColumn();
        if ($countyLatest) {
            $s=$pdo->prepare("SELECT COALESCE(SUM(outages),0) outages, COALESCE(SUM(customers),0) customers FROM md_power_outages_county WHERE dt_stamp=?");
            $s->execute([$countyLatest]); $r=$s->fetch();
            $outage=['outages'=>(int)$r['outages'],'customers'=>(int)$r['customers'],'percent'=>(float)$r['customers']>0?(float)$r['outages']/(float)$r['customers']*100:null,'dt_stamp'=>$countyLatest,'source'=>'county_fallback'];
        }
    }
    $gas=$pdo->query("SELECT price_date, regular, mid_grade, premium, diesel FROM usa_state_gas_prices WHERE state_code='MD' OR state_name='Maryland' ORDER BY price_date DESC LIMIT 1")->fetch() ?: null;
    $metarCount=(int)$pdo->query("SELECT COUNT(DISTINCT station_id) FROM aviation_metar")->fetchColumn();
    $alertSummary=current_weather_alert_groups($pdo);
    $activeAlerts=count($alertSummary['groups']);
    $activeAlertRecords=(int)$alertSummary['record_count'];
    $activeAlertEventTypes=(int)$alertSummary['event_type_count'];
    $riverRow=$pdo->query("SELECT COUNT(*) AS total, SUM(CASE WHEN UPPER(REPLACE(COALESCE(c.flood_category,''),'_',' ')) IN ('ACTION','MINOR','MODERATE','MAJOR') THEN 1 ELSE 0 END) AS elevated, MAX(COALESCE(c.source_polled_at,g.last_seen_at)) AS latest_poll FROM nwps_gauges g LEFT JOIN nwps_stageflow_current c ON c.gauge_id=g.gauge_id WHERE g.state_code IN ('PA','MD','VA','WV','DC','DE') AND g.active=1 AND g.active_flag=1")->fetch() ?: ['total'=>0,'elevated'=>0,'latest_poll'=>null];
    $rivers=['total'=>(int)$riverRow['total'],'elevated'=>(int)$riverRow['elevated'],'latest_poll'=>$riverRow['latest_poll']];
    $roads=['total'=>0,'incident'=>0,'weather'=>0,'construction'=>0,'event'=>0,'other'=>0,'latest_poll'=>null];
    try {
        $roadRow=$pdo->query("SELECT COUNT(*) AS total,
            SUM(CASE WHEN accident_flag=1 OR hazmat_flag=1 OR fire_flag=1 OR debris_flag=1 OR trees_flag=1 OR wire_flag=1 THEN 1 ELSE 0 END) AS incident,
            SUM(CASE WHEN NOT (accident_flag=1 OR hazmat_flag=1 OR fire_flag=1 OR debris_flag=1 OR trees_flag=1 OR wire_flag=1) AND (water_flag=1 OR weather_flag=1 OR snow_flag=1 OR ice_flag=1) THEN 1 ELSE 0 END) AS weather,
            SUM(CASE WHEN NOT (accident_flag=1 OR hazmat_flag=1 OR fire_flag=1 OR debris_flag=1 OR trees_flag=1 OR wire_flag=1 OR water_flag=1 OR weather_flag=1 OR snow_flag=1 OR ice_flag=1) AND construction_flag=1 THEN 1 ELSE 0 END) AS construction,
            SUM(CASE WHEN NOT (accident_flag=1 OR hazmat_flag=1 OR fire_flag=1 OR debris_flag=1 OR trees_flag=1 OR wire_flag=1 OR water_flag=1 OR weather_flag=1 OR snow_flag=1 OR ice_flag=1 OR construction_flag=1) AND (parade_flag=1 OR special_flag=1 OR farmers_flag=1) THEN 1 ELSE 0 END) AS event_count,
            MAX(COALESCE(source_polled_at,last_seen_at)) AS latest_poll
            FROM md_road_closures_current
            WHERE current_status='ACTIVE' AND (closure_end_utc IS NULL OR closure_end_utc >= UTC_TIMESTAMP() - INTERVAL 1 HOUR)")->fetch();
        if ($roadRow) {
            $roads=['total'=>(int)$roadRow['total'],'incident'=>(int)$roadRow['incident'],'weather'=>(int)$roadRow['weather'],'construction'=>(int)$roadRow['construction'],'event'=>(int)$roadRow['event_count'],'other'=>0,'latest_poll'=>$roadRow['latest_poll']];
            $roads['other']=max(0,$roads['total']-$roads['incident']-$roads['weather']-$roads['construction']-$roads['event']);
        }
    } catch (Throwable $ignored) {}
    return compact('outage','gas','metarCount','activeAlerts','activeAlertRecords','activeAlertEventTypes','rivers','roads');
});
