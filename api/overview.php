<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/alerts_data.php';
safe_endpoint(function (): array {
    $pdo = db();
    $latest = $pdo->query("SELECT MAX(dt_stamp) FROM md_power_outages_county")->fetchColumn();
    $outage = ['outages'=>0,'customers'=>0,'percent'=>0,'dt_stamp'=>$latest];
    if ($latest) {
        $s=$pdo->prepare("SELECT COALESCE(SUM(outages),0) outages, COALESCE(SUM(customers),0) customers FROM md_power_outages_county WHERE dt_stamp=?");
        $s->execute([$latest]); $r=$s->fetch();
        $outage=['outages'=>(int)$r['outages'],'customers'=>(int)$r['customers'],'percent'=>(float)$r['customers']>0?(float)$r['outages']/(float)$r['customers']*100:0,'dt_stamp'=>$latest];
    }
    $gas=$pdo->query("SELECT price_date, regular, mid_grade, premium, diesel FROM usa_state_gas_prices WHERE state_code='MD' OR state_name='Maryland' ORDER BY price_date DESC LIMIT 1")->fetch() ?: null;
    $metarCount=(int)$pdo->query("SELECT COUNT(DISTINCT station_id) FROM aviation_metar")->fetchColumn();
    $alertSummary=current_weather_alert_groups($pdo);
    $activeAlerts=count($alertSummary['groups']);
    $activeAlertRecords=(int)$alertSummary['record_count'];
    $activeAlertEventTypes=(int)$alertSummary['event_type_count'];
    $riverRow=$pdo->query("SELECT COUNT(*) AS total, SUM(CASE WHEN UPPER(REPLACE(COALESCE(c.flood_category,''),'_',' ')) IN ('ACTION','MINOR','MODERATE','MAJOR') THEN 1 ELSE 0 END) AS elevated, MAX(COALESCE(c.source_polled_at,g.last_seen_at)) AS latest_poll FROM md_nwps_gauges g LEFT JOIN md_nwps_stageflow_current c ON c.gauge_id=g.gauge_id WHERE g.state_code='MD' AND g.active=1 AND g.active_flag=1")->fetch() ?: ['total'=>0,'elevated'=>0,'latest_poll'=>null];
    $rivers=['total'=>(int)$riverRow['total'],'elevated'=>(int)$riverRow['elevated'],'latest_poll'=>$riverRow['latest_poll']];
    $roadTable=false;
    return compact('outage','gas','metarCount','activeAlerts','activeAlertRecords','activeAlertEventTypes','rivers','roadTable');
});
