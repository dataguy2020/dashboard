# Files Needed for the Regional Polygon Update

Place copies of the following files in this directory before editing/importing NiFi. Do **not** put database passwords, API tokens, or encrypted controller-service values in this folder.

## Required from NiFi

1. **Current weather process-group export**
   - Suggested name: `weather_current_nifi_2_9.json`
   - Must include processors, connections, controller services, input/output ports, and parameter contexts used by the weather flow.

2. **Current database process-group export** (only if weather alerts are written through a separate Database group)
   - Suggested name: `database_current_nifi_2_9.json`
   - Needed to identify the correct input port and PutSQL/record writer path for `weather_alerts` and `nws_alert_zones`.

3. **Relevant parent-canvas connection details**
   - Screenshot or export showing how the weather group connects to the database group.
   - Required because group-scoped NiFi versioned-flow exports cannot safely create parent-canvas port connections by themselves.

4. **A list of current controller-service IDs/names**
   - Especially the NWS HTTP service, SSL context if used, JSON readers/writers, and database connection pool.
   - Redact sensitive property values.

## Required from the database

5. **Authoritative table schema** for these tables:

```text
weather_alerts
nws_alert_zones
```

Use one of these commands and save the results as text files:

```sql
SHOW CREATE TABLE weather_alerts;
SHOW CREATE TABLE nws_alert_zones;
```

Suggested names:

```text
weather_alerts_schema.sql
nws_alert_zones_schema.sql
```

6. **Existing indexes and row counts**

Save the results of:

```sql
SHOW INDEX FROM weather_alerts;
SHOW INDEX FROM nws_alert_zones;
SELECT COUNT(*) AS weather_alert_count FROM weather_alerts;
SELECT COUNT(*) AS zone_count FROM nws_alert_zones;
```

## Required from the dashboard

7. Copy these source files if they differ from the workspace versions:

```text
api/alert_map.php
api/alerts_data.php
api/event_alert_map.php
assets/chesapeake.js
index.php
```

They identify existing geometry resolution, the current active-alert selector, event-report map behavior, and visible Maryland-only wording.

## Helpful diagnostics

8. A redacted NiFi bulletin/error sample if the NWS API currently returns 4xx/5xx/429 errors.
9. One sample active-alert JSON response for each state when an alert exists, with its `geometry`, `affectedZones`, and `geocode` sections intact.
10. One sample `nws_alert_zones` row for a county (`*C###`), forecast zone (`*Z###`), and marine zone (`ANZ###`) if present.

## Do not include

- Database passwords or JDBC URLs containing credentials
- NiFi sensitive-property values
- Private keys, certificates, or keystores
- FOUO or restricted evacuation-zone data
- Any production FlowFile content containing protected data
