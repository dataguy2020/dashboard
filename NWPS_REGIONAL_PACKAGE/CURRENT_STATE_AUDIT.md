# Current Flow Audit

Source: user's current NiFi JSON.

Occurrences detected:
- md_nwps_gauges: 2
- md_nwps_stageflow_current: 2
- md_nwps_stageflow_history: 2
- md_nwps_river_observations: 0
- literal 'Maryland': 14

Confirmed current characteristics:
- NiFi bundle version 2.9.0
- process group identifier/name remains MDRiverData in baseline
- Maryland-only filtering is present
- gauge state is hard-coded to MD
- SQL builder uses md_nwps_* tables
- national gauge catalog is directly part of current polling flow

This is the baseline to transform; do not use a pre-renamed JSON as the baseline.
