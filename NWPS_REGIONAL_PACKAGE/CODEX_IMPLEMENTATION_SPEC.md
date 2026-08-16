# NWPS REGIONAL MIGRATION FROM CURRENT MD-ONLY STATE
## Authoritative Codex Implementation Specification

## 1. Current state (IMPORTANT)

The production starting point is NOT already renamed.

The supplied current river flow:
- is Apache NiFi 2.9.0
- is named `MDRiverData`
- filters only Maryland gauges
- calls the national `/nwps/v1/gauges` endpoint on the current polling schedule
- hard-codes `nwps.state.code = MD`
- writes to:
  - `md_nwps_gauges`
  - `md_nwps_stageflow_current`
  - `md_nwps_stageflow_history`

The live database still uses the `md_nwps_*` table names.

DO NOT assume `nwps_*` already exists in production.

---

## 2. Target state

Migrate to neutral regional tables:

| Current production | Target |
|---|---|
| `md_nwps_gauges` | `nwps_gauges` |
| `md_nwps_river_observations` | `nwps_river_observations` |
| `md_nwps_stageflow_current` | `nwps_stageflow_current` |
| `md_nwps_stageflow_history` | `nwps_stageflow_history` |

Then implement regional coverage for:
- PA
- MD
- VA
- WV
- DC
- DE

Target NiFi: **2.9.0**

---

## 3. Required architecture

```text
                     NOAA
                      │
              /nwps/v1/gauges
                      │
                  12 hours
                      │
                      ▼
             REGIONAL GAUGE CACHE
                 nwps_gauges
                      │
      ┌───────────────┼─────────────────┐
      │               │                 │
      PA              MD               VA
      WV              DC               DE
      │               │                 │
      └───────────────┼─────────────────┘
                      │
               every 10 minutes
                      │
                      ▼
             SELECT gauge_id
                      │
                      ▼
                 SplitRecord
                      │
                 one gauge
                      │
                      ▼
https://api.water.noaa.gov/nwps/v1/gauges/
             ${gauge.id}/stageflow
                      │
                      ▼
                    NOAA
                      │
                      ▼
             Normalize response
                  /       \
                 /         \
                ▼           ▼
             CURRENT      HISTORY
```

The national gauge catalog is DISCOVERY ONLY after migration.

The 10-minute StageFlow cycle MUST use IDs from `nwps_gauges`.

---

## 4. Mandatory deployment phases

### Phase A — Prepare
1. Back up the production database.
2. Export the current NiFi river process group.
3. Stop the NWPS river process group.
4. Drain/account for queued NWPS FlowFiles.
5. Record row counts for all current `md_nwps_*` tables.
6. Confirm the current database-side NiFi writer is stopped or will not receive old-name SQL during migration.

### Phase B — Database rename
Run a migration that renames the live tables:
- `md_nwps_gauges` -> `nwps_gauges`
- `md_nwps_river_observations` -> `nwps_river_observations`
- `md_nwps_stageflow_current` -> `nwps_stageflow_current`
- `md_nwps_stageflow_history` -> `nwps_stageflow_history`

Preserve all existing data.

Update/recreate:
- foreign keys
- views
- procedures
- triggers
- events
- any schema object referencing old names

### Phase C — Regional schema extension
Extend `nwps_gauges` to support persistent regional cache and polling health.

Required/desired fields:
```sql
state_code
active
source_polled_at
last_seen_at
last_stageflow_poll_at
last_stageflow_success_at
last_http_status
consecutive_failures
```

`state_code` MUST NOT default every new row to `MD`.

Create:
```text
nwps_poll_runs
```

for catalog/stageflow health.

### Phase D — Deploy regional NiFi 2.9.0 flow
Only after the database rename succeeds, deploy the new NiFi flow that references `nwps_*`.

### Phase E — First catalog population
Run one controlled successful regional catalog refresh and verify:
```text
PA
MD
VA
WV
DC
DE
```

### Phase F — Enable 10-minute cached StageFlow poll
Enable cached-ID polling only after the cache contains expected regional gauges.

---

## 5. Catalog flow requirements

### Schedule
12 hours, PRIMARY node.

### Endpoint
```text
https://api.water.noaa.gov/nwps/v1/gauges
```

### Filter
Normalize and keep only:
```text
PA MD VA WV DC DE
```

Recognize full state names where needed:
- Pennsylvania
- Maryland
- Virginia
- West Virginia
- District of Columbia / Washington DC variants
- Delaware

### Destination
Upsert metadata into:
```text
nwps_gauges
```

DO NOT truncate.

DO NOT globally deactivate gauges on catalog failure.

DO NOT make StageFlow polling depend on a successful catalog call.

---

## 6. Cached-ID StageFlow flow

### Schedule
Every 10 minutes, PRIMARY node for poll generation.

### Query
```sql
SELECT gauge_id, state_code
FROM nwps_gauges
WHERE active = 1
  AND state_code IN ('PA','MD','VA','WV','DC','DE')
ORDER BY state_code, gauge_id;
```

### Fan out
Use record output + SplitRecord:
```text
one record = one gauge
```

Attributes:
```text
nwps.gauge.id
nwps.state.code
nwps.stageflow.url
```

URL:
```text
https://api.water.noaa.gov/nwps/v1/gauges/${nwps.gauge.id}/stageflow
```

---

## 7. Database process group boundary

The existing river process group has no DBCP controller service and emits SQL through its output port.

The existing database process group should remain the owner of DB connectivity where practical.

Preferred design:
1. Database process group executes cached-ID SELECT using existing DBCP service.
2. Database process group emits cached gauge records from a new output port.
3. River process group receives them via a new input port.
4. River process group SplitRecord -> attributes -> InvokeHTTP.
5. Normalized SQL returns through the existing database writer path.

Do not introduce a second unnecessary database controller service into the river process group unless justified.

---

## 8. Replace current Maryland-only logic

The current filter processor must no longer contain logic equivalent to:
```groovy
boolean isMaryland = ...
if (!isMaryland) return
```

Remove hard-code:
```text
nwps.state.code = MD
```

Replace with normalized regional state.

Rename processor labels/comments:
- `Schedule Maryland Gauge Poll`
- `Filter Maryland + Create StageFlow Requests`
- Maryland-only User-Agent wording
- `Maryland_River_Data`
- `MDRiverDataOutput` if appropriate

Prefer neutral names such as:
```text
Regional_NWPS_River_Data
Schedule Regional Gauge Inventory
Filter + Normalize Regional Gauges
NWPSRiverDataOutput
```

Identifiers should be preserved when modifying existing processors unless creating new components.

---

## 9. SQL builder changes

Every executable old table reference must change:
```text
md_nwps_gauges              -> nwps_gauges
md_nwps_stageflow_current   -> nwps_stageflow_current
md_nwps_stageflow_history   -> nwps_stageflow_history
md_nwps_river_observations  -> nwps_river_observations
```

The gauge upsert must use:
```text
nwps.state.code
```
instead of `'MD'`.

Current-data behavior:
- do not overwrite good current data with an empty/failed response
- update only on valid successful normalization

History behavior:
- preserve OBSERVED and FORECAST
- retain deterministic idempotency / unique-key behavior

---

## 10. NOAA failure resilience

### Catalog timeout
If `/gauges` times out:
- preserve `nwps_gauges`
- keep existing active gauge IDs
- 10-minute StageFlow poll continues
- no rows are cleared
- no mass deactivation

### Individual StageFlow failure
Retry individual gauge:
- 30 sec
- 60 sec
- 2 min
- 5 min

After retry budget:
- preserve last current data
- increment failure count
- continue other gauges
- next scheduled run retries normally

Treat:
- timeout: retryable
- HTTP 429: retryable
- HTTP 5xx: retryable
- normal non-408/429 4xx: log/non-retry for that cycle

Start InvokeHTTP concurrency around 3.

---

## 11. Poll health

Create `nwps_poll_runs` with at least:
```text
poll_id
poll_type
started_at
completed_at
gauges_requested
gauges_succeeded
gauges_failed
http_200_count
http_404_count
http_429_count
http_5xx_count
timeout_count
status
error_message
```

Poll types:
```text
CATALOG
STAGEFLOW
```

Update per-gauge health:
```text
last_stageflow_poll_at
last_stageflow_success_at
last_http_status
consecutive_failures
```

---

## 12. Stale gauge policy

Only evaluate missing gauges after a SUCCESSFUL complete catalog request.

Recommended:
- keep existing gauge active through transient catalog failures
- mark inactive only after not seen in successful catalogs for 7 days

Never interpret a failed catalog as an empty catalog.

---

## 13. Required deliverables

Codex must produce:

1. `01_rename_md_nwps_to_nwps.sql`
2. `02_extend_nwps_regional_schema.sql`
3. `03_nwps_regional_rollback.sql`
4. `04_nwps_regional_validation.sql`
5. `riverData_regional_nifi_2_9.json`
6. `database_regional_nifi_2_9.json`
7. `databaseDump_regional.sql`
8. `NWPS_REGIONAL_CHANGELOG.md`
9. `NWPS_REGIONAL_VALIDATION.md`

---

## 14. Required validation

### Old names after final deployment
```bash
grep -RniE 'md_nwps_(gauges|river_observations|stageflow_current|stageflow_history)' \
  riverData_regional_nifi_2_9.json \
  database_regional_nifi_2_9.json \
  databaseDump_regional.sql
```

Expected:
no executable references.

### Maryland-only hard-codes
```bash
grep -RniE 'Filter Maryland|Maryland NWPS|isMaryland|Schedule Maryland|nwps.state.code.*MD' \
  riverData_regional_nifi_2_9.json
```

Review all results; executable Maryland-only logic must be gone.

### State cache
```sql
SELECT state_code, COUNT(*) gauge_count
FROM nwps_gauges
WHERE active = 1
GROUP BY state_code
ORDER BY state_code;
```

Expected state codes:
```text
DC DE MD PA VA WV
```

### Catalog-failure test
Force/simulate `/gauges` failure and prove:
- `nwps_gauges` row counts remain
- StageFlow poll still executes from DB cache
- current/history continue updating

### NiFi
- imports into NiFi 2.9.0
- no Flow Registry dependency
- processors valid
- controller services valid
- one regional poll generated per schedule, not one per cluster node

---

## 15. Acceptance criteria

Complete only when:
- production data is migrated from `md_nwps_*` to `nwps_*`
- PA/MD/VA/WV/DC/DE are populated
- catalog normally runs every 12 hours
- StageFlow normally runs every 10 minutes from cached IDs
- catalog timeout cannot stop StageFlow polling
- one request is made per active cached gauge
- current/history are maintained
- failed individual gauges do not fail the whole run
- last-known-good data is preserved
- no executable `md_nwps_*` references remain
- no Maryland-only filter remains
- NiFi 2.9.0 import and controlled live poll succeed
