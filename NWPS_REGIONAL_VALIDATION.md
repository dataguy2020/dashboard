# NWPS regional validation and controlled rollout

## Static checks completed

* JSON syntax: run the two `python -m json.tool` commands below.
* Production read-only preflight completed 2026-08-16: `nwps_gauges`, `nwps_poll_runs`, `nwps_river_observations`, `nwps_stageflow_current`, and `nwps_stageflow_history` exist; no legacy table was present; `MD | active=1 | 213` was confirmed.
* The generated definitions use NiFi 2.9.0 bundle versions only and add no Flow Registry dependency.
* No executable old table reference or Maryland-only filtering remains. `MD` occurs only in the required regional state allow-list / full-state normalization.

## Required import and controlled test

1. Stop the current Maryland-only river flow. Import both definitions disabled. Wire the two cross-process-group ports listed in the changelog. Enable controller services, then enable only **Schedule Regional Gauge Catalog** for one controlled run.
2. Verify cache coverage:

```sql
SELECT state_code, active, COUNT(*) AS gauge_count FROM nwps_gauges GROUP BY state_code, active ORDER BY state_code, active DESC;
SELECT DISTINCT state_code FROM nwps_gauges WHERE active=1 AND (state_code IS NULL OR state_code='' OR state_code NOT IN ('PA','MD','VA','WV','DC','DE'));
```

The second query must return zero rows and the first must show all six jurisdictions active before enabling normal schedules. Existing Maryland records are upserted, never blindly deleted.

3. Enable **Select Active Regional NWPS Gauge Cache** for one controlled cycle, then inspect:

```sql
SELECT g.state_code, COUNT(*) AS current_rows FROM nwps_stageflow_current c JOIN nwps_gauges g USING (gauge_id) GROUP BY g.state_code ORDER BY g.state_code;
SELECT g.state_code, h.record_type, COUNT(*) AS history_rows FROM nwps_stageflow_history h JOIN nwps_gauges g USING (gauge_id) GROUP BY g.state_code,h.record_type ORDER BY g.state_code,h.record_type;
SELECT poll_type,status,SUM(gauges_requested) requested,SUM(gauges_succeeded) succeeded,SUM(gauges_failed) failed FROM nwps_poll_runs WHERE started_at >= UTC_TIMESTAMP()-INTERVAL 30 MINUTE GROUP BY poll_type,status;
```

4. Catalog-failure resilience: temporarily disable outbound access only for `/nwps/v1/gauges`, let the independent 10-minute cache query run once, and verify:

```sql
SELECT COUNT(*) AS active_cached_gauges FROM nwps_gauges WHERE active=1 AND state_code IN ('PA','MD','VA','WV','DC','DE');
SELECT status,error_message FROM nwps_poll_runs WHERE poll_type='CATALOG' ORDER BY poll_id DESC LIMIT 1;
SELECT MAX(source_polled_at) AS latest_current_update FROM nwps_stageflow_current;
```

The cache count must remain nonzero; catalog health must show failure; StageFlow current/history timestamps must continue advancing. Remove the network block afterwards.

## Static commands

```bash
python -m json.tool riverData_regional_nifi_2_9.json > /dev/null
python -m json.tool database_regional_nifi_2_9.json > /dev/null
grep -RniE 'md_nwps_(gauges|river_observations|stageflow_current|stageflow_history)' riverData_regional_nifi_2_9.json database_regional_nifi_2_9.json databaseDump_regional.sql
grep -RniE 'Filter Maryland|Schedule Maryland|isMaryland|Maryland NWPS|nwps.state.code.*MD' riverData_regional_nifi_2_9.json
```

Live controlled inventory, StageFlow, and forced catalog-failure tests require NiFi production deployment authority and were deliberately not run from this application workspace.
