# NWPS Regional Migration — Starting From Current md_nwps_* Production State

This package supersedes the earlier package that assumed the rename had already occurred.

Your actual starting point is:
- NiFi 2.9.0 current Maryland-only river flow
- live database uses md_nwps_* tables

Target:
- nwps_* neutral tables
- PA / MD / VA / WV / DC / DE
- /gauges inventory every 12 hours
- persistent DB gauge cache
- cached per-gauge StageFlow polling every 10 minutes
- current/history normalization
- resilience to catalog timeouts

Give the entire ZIP to Codex and paste CODEX_PROMPT.txt.
