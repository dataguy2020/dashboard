# Deploy the Regional NWS Alert Polygon Flows

## Files to import

1. `wxalerts.json` — replaces the Maryland-only weather alert group.
2. `nws-alert-zone-cache.json` — deploy this only if the current `NWSAlertZoneGeoCache` group is not already imported/running. It has the same regional zone-cache logic as the supplied `NWSGeo.json`, with clearer regional metadata.

`database2.json` does not change. Keep the current database group and its `WXInput` → `PutSQL - Weather Alerts` connection.

## Parent-canvas connection

After importing/replacing the weather group, connect:

```text
weatherAlerts-Regional-MD-DE-DC-VA-PA-WV-NJ-NY / WXAlertsInput
  → Database / WXInput
```

## Start order

1. Stop the old Maryland-only weather group.
2. Import the regional weather JSON as its replacement.
3. Confirm its `WXAlertsInput` output port is connected to Database `WXInput`.
4. Start/verify `NWSAlertZoneGeoCache`.
5. Start the regional weather group.
6. Run the checks in `VALIDATION.sql` after the next five-minute cycle.

## Expected behavior

- Eight state-specific NWS alert requests run every five minutes: MD, DE, DC, VA, PA, WV, NJ, NY.
- The alert `source_area` is populated from the request state rather than hard-coded to MD.
- Direct NWS geometry, `affectedZones`, and UGC references flow to `weather_alerts`.
- The zone cache resolves referenced regional NWS zones, including referenced Atlantic/coastal (`ANZ`), Lake Erie (`LEZ`), and Lake Ontario (`LOZ`) marine zones.
- Text-only NWS alerts remain text-only on the dashboard.
