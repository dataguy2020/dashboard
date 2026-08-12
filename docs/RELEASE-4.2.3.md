# Chesapeake Operations Dashboard 4.2.3

This release corrects aviation time display. FAA operational periods and METAR observation timestamps are now shown in UTC/Zulu as the primary time, with a daylight-saving-aware Eastern conversion beneath them.

No database migration or NiFi update is required when the existing normalized FAA UTC fields are populated.
