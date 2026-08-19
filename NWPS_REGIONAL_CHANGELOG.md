# NWPS regional NiFi 2.9.0 change log

## Production schema decision

Validation found the completed regional tables and health columns already present, with 213 active MD cache rows and no old tables. No migration is supplied or should be run. `databaseDump_regional.sql` is a non-destructive schema-only snapshot.

## River definition

Modified preserved IDs: `1574e0e4-7214-356f-9acd-7eae77f8caed` is now **Schedule Regional Gauge Catalog** (PRIMARY, 12 hours); `8d1c4a00-5045-330d-bff8-ea696d29bfcd` is the PRIMARY catalog GET; `5972b8d1-e1c0-33d1-8d61-8ab965e0ba91` now filters/normalizes PA, MD, VA, WV, DC, DE and emits only cache upserts; `470e0508-cbce-34f7-9d5d-46653e240963` is **GET Cached Gauge StageFlow** (3 tasks, 30s connect/90s read); `77e782fa-46cc-3da5-bc3c-54add4c92793` writes regional current/history/observations; output port `4b7ac7b0-903c-364c-8be9-e418d44e146e` is now **NWPSRegionalDataOutput**.

Added: `NWPSGaugeCacheInput` (`...a001`), JSON reader (`...a002`), SplitRecord (`...a003`), request attributes (`...a004`), request failure SQL (`...a005`), catalog failure SQL (`...a006`), and four one-attempt RetryFlowFile stages (`...a010`–`...a013`) with 30s, 60s, 2m, and 5m penalties. Retryable InvokeHTTP relationships traverse that chain; a final failure records health and preserves current data.

The catalog only upserts successful regional inventory records. It neither truncates nor deactivates cache rows, so an unavailable catalog does not affect the independent cached polling path. The StageFlow SQL preserves `nwps_river_observations`, validates payloads before current upsert, preserves deterministic history hashes, and writes per-request `nwps_poll_runs` health rows.

## Database definition

Preserved DBCP `26b48cc8-14df-359c-b9a1-1c3a6b5e4fcb`; renamed only the related river input/writer/retry components. Added PRIMARY, 10-minute ExecuteSQLRecord `...a103`, JSON writer `...a101`, and output port **NWPSGaugeCacheOutput** (`...a102`). Its SQL selects active PA/MD/VA/WV/DC/DE cache rows. No Disney component, table, or connection was changed.

## Deployment connection

After importing both definitions, connect database **NWPSGaugeCacheOutput** to river **NWPSGaugeCacheInput**, and river **NWPSRegionalDataOutput** to database **NWPSRegionalDataInput**. Cross-group connections cannot be represented inside separate process-group export files.

## NiFi import compatibility

Every versioned connection in both exported definitions now has an explicit `labelIndex: 0`. This avoids the NiFi 2.9.0 update/import failure caused when `VersionedConnection.getLabelIndex()` is null. It changes only connection-label placement metadata; it does not alter processors, relationships, schedules, SQL, or data flow.

## Canvas layout

The river process group has been rearranged into dedicated catalog, cached-gauge polling, database-output, retry, and terminal-failure lanes. All 18 connections now carry explicit bend points, including four separate return lanes from the staged retry processors to `GET Cached Gauge StageFlow`; this prevents NiFi from drawing overlapping paths as one connection. These are visual-layout changes only.

## NiFi relationship validation repair

The initial export omitted three required `success` connections. `Normalize Regional Gauge Catalog SQL`, `Record Catalog Failure SQL`, and `Record NWPS Request Failure SQL` now each send generated SQL FlowFiles to `NWPSRegionalDataOutput`. The `Create Cached StageFlow Request Attributes` connection now uses NiFi 2.9.0's actual `success` relationship, and it is no longer simultaneously auto-terminated. Its bundle metadata is explicitly `nifi-update-attribute-nar` 2.9.0.

## Live NiFi validation repair

Against the reported NiFi 2.9.0 validation errors, added controller service `NWPS Gauge Cache Split JSON Writer` (`...a007`, `JsonRecordSetWriter`) and configured it as `Split Cached Regional Gauge Records`' required `Record Writer`. `GET NWPS Regional Gauge Catalog` now executes on `ALL`, because it has an incoming connection; the upstream 12-hour `Schedule Regional Gauge Catalog` remains `PRIMARY`, preserving one catalog run cluster-wide.
