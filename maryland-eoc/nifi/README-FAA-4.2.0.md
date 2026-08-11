# FAA advisory ingestion changes for dashboard 4.2.0

## Required processor sequence

1. Keep the existing FAA `InvokeHTTP` and XML/advisory extraction processors.
2. Preserve the complete operational advisory text in the FlowFile content.
3. Add `ExecuteScript` named **Parse FAA Operational Details** using `ParseFaaAdvisory.groovy`.
4. Route `success` to the processors that write the history and current-status tables.
5. Update both SQL statements with the fields below.

## New attributes

`faa.ground_stop_period_raw`, `faa.ground_stop_start_utc`, `faa.ground_stop_end_utc`, `faa.dep_facilities_included`, `faa.previous_total_delay`, `faa.previous_max_delay`, `faa.previous_avg_delay`, `faa.new_total_delay`, `faa.new_max_delay`, `faa.new_avg_delay`, `faa.probability_extension`, `faa.impacting_condition`, `faa.comments`, and `faa.raw_advisory`.

## SQL value fragment

Append these columns to both the history INSERT and current-status UPSERT:

```sql
ground_stop_period_raw, ground_stop_start_utc, ground_stop_end_utc,
dep_facilities_included,
previous_total_delay, previous_max_delay, previous_avg_delay,
new_total_delay, new_max_delay, new_avg_delay,
probability_extension, impacting_condition, faa_comments, raw_advisory
```

Use these corresponding values:

```sql
NULLIF('${faa.ground_stop_period_raw:replace("'", "''")}', ''),
NULLIF('${faa.ground_stop_start_utc}', ''),
NULLIF('${faa.ground_stop_end_utc}', ''),
NULLIF('${faa.dep_facilities_included:replace("'", "''")}', ''),
NULLIF('${faa.previous_total_delay}', ''),
NULLIF('${faa.previous_max_delay}', ''),
NULLIF('${faa.previous_avg_delay}', ''),
NULLIF('${faa.new_total_delay}', ''),
NULLIF('${faa.new_max_delay}', ''),
NULLIF('${faa.new_avg_delay}', ''),
NULLIF('${faa.probability_extension:replace("'", "''")}', ''),
NULLIF('${faa.impacting_condition:replace("'", "''")}', ''),
NULLIF('${faa.comments:replace("'", "''")}', ''),
NULLIF('${faa.raw_advisory:replace("'", "''")}', '')
```

The normalized values are UTC database values. Do not call `CONVERT_TZ(..., 'UTC', 'America/New_York')` in NiFi. The dashboard formats FAA values as Zulu.

## Current-table UPSERT

Add every new field to `ON DUPLICATE KEY UPDATE`, for example:

```sql
ground_stop_period_raw = VALUES(ground_stop_period_raw),
ground_stop_start_utc = VALUES(ground_stop_start_utc),
ground_stop_end_utc = VALUES(ground_stop_end_utc),
dep_facilities_included = VALUES(dep_facilities_included),
previous_total_delay = VALUES(previous_total_delay),
previous_max_delay = VALUES(previous_max_delay),
previous_avg_delay = VALUES(previous_avg_delay),
new_total_delay = VALUES(new_total_delay),
new_max_delay = VALUES(new_max_delay),
new_avg_delay = VALUES(new_avg_delay),
probability_extension = VALUES(probability_extension),
impacting_condition = VALUES(impacting_condition),
faa_comments = VALUES(faa_comments),
raw_advisory = VALUES(raw_advisory)
```

## Verification

After one BWI ground-stop record is processed, verify:

```sql
SELECT airport_code, ground_stop_period_raw, ground_stop_start_utc,
       ground_stop_end_utc, dep_facilities_included,
       previous_total_delay, previous_max_delay, previous_avg_delay,
       new_total_delay, new_max_delay, new_avg_delay,
       probability_extension, impacting_condition, faa_comments
FROM faa_airport_current_status
WHERE airport_code='BWI' AND active=1;
```
