# Future Weather-Alert Risk Outlook

## Purpose

Add a decision-support feature that estimates whether weather conditions are becoming favorable for **future official NWS alerts** in the Chesapeake operating region:

- Pennsylvania (PA)
- Maryland (MD)
- Delaware (DE)
- Virginia (VA)
- West Virginia (WV)
- District of Columbia (DC)

This feature must not predict, imitate, replace, or be labeled as an official National Weather Service product. It is an internal planning aid that combines official outlooks, observed conditions, and locally stored historical outcomes.

> **Required public-facing wording:** “Future Risk Outlook — decision support only. This is not an official NWS watch, warning, advisory, or forecast. Follow active NWS alerts and local emergency guidance.”

Active alerts remain the source of truth. The dashboard must always prioritize an actual active NWS alert over every risk score.

## What users should see

Create an internal `Alert Outlook` section after the initial implementation is validated. Display one row per affected county, NWS forecast zone, or marine zone, grouped by state.

| Status | Meaning | Recommended operator action |
|---|---|---|
| `ACTIVE ALERT` | An official NWS alert currently applies. | Open the official alert text and follow the established response procedure. |
| `ELEVATED` | Multiple forecast and/or observed signals support increased alert potential. | Review official outlooks and prepare staffing, communications, or monitoring actions. |
| `POSSIBLE` | A relevant signal exists, but evidence or confidence is limited. | Monitor the next scheduled update. |
| `NO ELEVATED SIGNAL` | No meaningful signal is currently available. | Continue normal monitoring. |
| `DATA INCOMPLETE` | Required input is stale, missing, or failed validation. | Do not infer safety; review source status. |

Each result must include:

- hazard family: severe thunderstorm/tornado, flash flood/flood, winter, heat, marine wind, or other;
- jurisdiction or zone name and state;
- risk level and numeric score;
- forecast window in Eastern Time;
- observed/sourced timestamp;
- concise, source-backed reasons, such as “SPC severe outlook overlaps jurisdiction” or “river stage rising toward action stage”;
- source links and source freshness;
- model/rule version.

Do not show a phrase such as “a Tornado Warning will be issued.” Use “elevated potential for tornado-related official alerts” instead.

## Appropriate lead times

| Window | Purpose | Primary input |
|---|---|---|
| 24–72 hours | Preparedness and staffing awareness | Official outlook products, forecasts, and historical seasonality |
| 6–24 hours | Operational readiness | Updated official outlooks, model/forecast signals, rainfall forecasts, marine forecast conditions |
| 0–6 hours | Near-term monitoring | Official outlooks plus radar/MRMS, observed rainfall, river trends, buoys, METAR, and active upstream alerts |
| Minutes | Official warning response | Active NWS alert feed and NWS geometry only |

Warnings are inherently near-real-time decisions. The NWS describes warnings as hazards that are occurring, imminent, or have a very high probability of occurrence; they must never be inferred solely from a historical model. See [NWS Watch vs. Warning vs. Advisory](https://www.weather.gov/media/twc/FAguide.pdf).

## Data inputs

### 1. Existing dashboard history

Use existing stored records as outcome data and local context:

- `weather_alerts`: official alerts, event type, severity, affected area, effective/expiration times, CAP revision/cancellation fields;
- `nwps_gauges` and `nwps_stageflow_current`: stage, flood category, observed/forecast values, action/minor/moderate/major thresholds;
- `radar_frames` and MRMS-derived data, after the MRMS work is implemented;
- marine/buoy and airport/METAR observations where applicable;
- historical outages and road closures only as impact context, not as weather-alert predictors.

Historical records can identify recurring local patterns, such as the frequency of flash-flood alerts in a county during a month. They cannot, on their own, determine that an alert will be issued today.

### 2. Official forecast and outlook products

Integrate only authoritative sources and save their issuance time, valid period, source URL, and retrieval time.

Priority products:

1. Storm Prediction Center (SPC) convective outlooks for severe thunderstorm and tornado potential.
2. Weather Prediction Center (WPC) excessive-rainfall outlooks for flash-flood potential.
3. NWS Weather Forecast Office forecasts/discussions and marine forecasts for the relevant offices.
4. NWS river forecasts and the existing NWPS gauge feed for river-flood potential.
5. National Digital Forecast Database (NDFD) or a similarly official gridded forecast source only after the specific fields and licensing/use conditions are confirmed.

SPC outlooks provide multi-day severe-weather risk guidance, and watches are typically issued closer to the event. See [NWS/SPC watches and warnings overview](https://www.weather.gov/media/bou/Mon_WEB_WWA.pdf).

### 3. Observations for near-term corroboration

Use observations to increase or reduce a short-window score, never to manufacture an official alert:

- MRMS/radar precipitation and storm movement;
- recent observed rainfall and accumulated rainfall where available;
- river stage, trend, and forecast stage;
- buoy wind/gust/wave observations for marine risk;
- METAR wind/visibility/flight-category observations;
- currently active upstream alerts immediately west/upstream of an affected jurisdiction.

## Geographic normalization

All inputs must be normalized to a documented geography before scoring.

1. Prefer county/independent-city polygons for PA, MD, DE, VA, WV, and DC.
2. Preserve NWS zone and marine-zone identifiers when supplied by the source.
3. Store both the source geography and the normalized dashboard jurisdiction.
4. Use polygon intersection, not text matching, when a source provides geometry.
5. Use a reviewed crosswalk only when an official product provides text zones without geometry.
6. Keep source coverage separate from a display boundary. A risk score must not claim coverage outside the official source geometry.

## Risk-scoring design

### Version 1: transparent rules, not machine learning

Implement a transparent rule score first. It is auditable, can be reviewed by operators, and avoids presenting an unvalidated model as a forecast.

Calculate an independent score for each `jurisdiction × hazard family × forecast window`.

Example inputs for a 0–100 score:

| Signal | Example contribution | Notes |
|---|---:|---|
| Official outlook geometry overlaps the jurisdiction | 20–45 | Weight increases with official category/level. |
| Official forecast explicitly mentions the hazard | 10–25 | Preserve the exact supporting phrase and URL. |
| Relevant observed trigger | 5–25 | Example: rising river stage, high observed wind, or heavy recent rainfall. |
| Similar historical outcomes | 0–10 | Use as a weak contextual adjustment only. |
| Active alert in an upstream/adjacent jurisdiction | 0–15 | Must be labeled as nearby/upstream, not local. |
| Missing or stale required data | cap at `POSSIBLE` or `DATA INCOMPLETE` | Never let missing data create a reassuring score. |

Suggested first thresholds:

- `0–29`: `NO ELEVATED SIGNAL`
- `30–59`: `POSSIBLE`
- `60–100`: `ELEVATED`
- any active official alert: `ACTIVE ALERT` regardless of calculated score
- missing/stale critical source: `DATA INCOMPLETE`

The exact weights and thresholds must be configuration values, not embedded in client JavaScript. Every result should include `score_explanation_json` showing each contributing signal and point value.

### Version 2: evaluated statistical model

Only consider a statistical classifier after a sufficiently large, cleaned history exists and Version 1 has been evaluated.

Potential features:

- month, hour, season, and jurisdiction;
- official outlook category and overlap percentage;
- forecast precipitation, wind, temperature, and instability fields where approved;
- preceding rainfall accumulation;
- river stage relative to action/minor/moderate/major thresholds and trend;
- marine and aviation observations;
- prior alert outcomes in the same local/forecast window.

A future model must output a calibrated probability, confidence interval/quality flag, and explanation. It must be back-tested by hazard, season, jurisdiction, and lead-time window. Do not use a generic “AI confidence” label.

## Database additions

Use a separate schema/table family so forecast-risk data cannot alter official alert records.

```sql
CREATE TABLE weather_risk_source_runs (
  run_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_name VARCHAR(80) NOT NULL,
  source_url TEXT NOT NULL,
  issued_at DATETIME NULL,
  valid_start_at DATETIME NULL,
  valid_end_at DATETIME NULL,
  retrieved_at DATETIME NOT NULL,
  status ENUM('SUCCESS','FAILED','EMPTY','STALE') NOT NULL,
  payload_sha256 CHAR(64) NULL,
  error_message TEXT NULL,
  INDEX idx_risk_source_runs_source_time (source_name, retrieved_at)
);

CREATE TABLE weather_risk_signals (
  signal_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id BIGINT UNSIGNED NOT NULL,
  jurisdiction_id VARCHAR(80) NOT NULL,
  state_code CHAR(2) NOT NULL,
  hazard_family VARCHAR(40) NOT NULL,
  signal_type VARCHAR(80) NOT NULL,
  signal_value DECIMAL(12,4) NULL,
  signal_text TEXT NULL,
  valid_start_at DATETIME NULL,
  valid_end_at DATETIME NULL,
  source_geometry JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_risk_signals_lookup (jurisdiction_id, state_code, hazard_family, valid_start_at),
  CONSTRAINT fk_risk_signals_run FOREIGN KEY (run_id) REFERENCES weather_risk_source_runs(run_id)
);

CREATE TABLE weather_risk_outlook_current (
  jurisdiction_id VARCHAR(80) NOT NULL,
  jurisdiction_name VARCHAR(160) NOT NULL,
  state_code CHAR(2) NOT NULL,
  hazard_family VARCHAR(40) NOT NULL,
  forecast_window_start_at DATETIME NOT NULL,
  forecast_window_end_at DATETIME NOT NULL,
  risk_level ENUM('NO_ELEVATED_SIGNAL','POSSIBLE','ELEVATED','DATA_INCOMPLETE') NOT NULL,
  risk_score DECIMAL(5,2) NULL,
  score_explanation_json JSON NOT NULL,
  source_freshness_json JSON NOT NULL,
  rule_version VARCHAR(40) NOT NULL,
  calculated_at DATETIME NOT NULL,
  PRIMARY KEY (jurisdiction_id, hazard_family, forecast_window_start_at),
  INDEX idx_risk_outlook_state (state_code, hazard_family, risk_level)
);

CREATE TABLE weather_risk_outlook_history LIKE weather_risk_outlook_current;
```

Before applying this DDL, compare the dashboard’s existing table naming, character set, timestamp convention, and foreign-key conventions. All timestamps must be stored and documented consistently; display them in Eastern Time.

## NiFi flow design

Create a dedicated processor group named `Future Weather Risk` rather than adding risk logic to the active-alert ingestion group.

### Suggested flow branches

```text
Official outlook source(s)
  → InvokeHTTP / source-specific retrieval
  → Validate response and capture source metadata
  → Normalize geometry, hazard, issue time, valid time
  → PutDatabaseRecord: weather_risk_source_runs + weather_risk_signals

Observed data (rivers, MRMS, buoys, METAR)
  → Read existing current tables or consume normalized flow
  → Derive only documented corroborating signals
  → PutDatabaseRecord: weather_risk_signals

Risk scorer
  → ExecuteGroovyScript or a reviewed service implementation
  → Load latest valid signals and source freshness
  → Apply versioned rules
  → PutDatabaseRecord: weather_risk_outlook_current + history
  → Route failures to a dedicated risk failure queue
```

### Scheduling

| Branch | Initial cadence | Notes |
|---|---|---|
| Official day 1–3 outlook retrieval | 15 minutes | Retain issue/valid periods; do not overwrite source provenance. |
| Forecast/discussion retrieval | 30–60 minutes | Match source publication frequency. |
| Near-term observations | 5–10 minutes | Align with existing source cadence. |
| Risk scorer | 10 minutes | Run only after validating required source freshness. |
| Historical evaluation job | Daily | No live-dashboard dependency. |

Each branch must send a clear success/failure record. A failed fetch must not silently preserve a stale `ELEVATED` label as current.

## API and user-interface requirements

Add a dedicated read-only API, for example `api/future_risk.php`, that returns:

```json
{
  "ok": true,
  "generated_at": "2026-08-21 12:00:00",
  "disclaimer": "Decision support only; not an official NWS alert or forecast.",
  "sources": [{"name":"SPC outlook","freshness":"CURRENT","url":"..."}],
  "outlooks": [{
    "jurisdiction_name": "Anne Arundel County",
    "state_code": "MD",
    "hazard_family": "SEVERE_CONVECTION",
    "risk_level": "ELEVATED",
    "risk_score": 67.5,
    "forecast_window_start_at": "...",
    "forecast_window_end_at": "...",
    "reasons": ["Official severe-weather outlook overlaps the county", "Thunderstorm wording in forecast"],
    "source_urls": ["..."]
  }]
}
```

UI rules:

- place the disclaimer above results and in any exported report;
- visually separate `ACTIVE ALERT` from future-risk statuses;
- link every source-backed reason to its official source;
- show `DATA INCOMPLETE` prominently when required data is stale;
- show the calculation time and next expected refresh;
- do not place the feature on the public wallboard until it has passed validation and a public communications review;
- never send risk scores through emergency-notification channels or label them as warnings.

## Validation and governance

Before operational use:

1. Build a historical outcome dataset from past official alerts and relevant outlook/observation snapshots.
2. Back-test by hazard family, state, county/zone, season, and lead-time window.
3. Measure precision, recall, false-alarm rate, missed-event rate, calibration, and lead time.
4. Review every elevated result during a pilot period with an operator/meteorological reviewer.
5. Maintain a change log for rule weights, data sources, scoring versions, and geometry/crosswalk revisions.
6. Establish acceptance criteria before raising any status above `POSSIBLE`.
7. Include a kill switch that disables scoring and returns `DATA INCOMPLETE` if source validation fails.

The initial goal is useful situational awareness, not automated action. False reassurance is a material risk, so missing/stale data must never display as “No elevated signal.”

## Implementation phases

### Phase 0 — data audit

- Verify historical `weather_alerts` completeness, CAP cancellation handling, timestamps, and geometry/area fields.
- Inventory available official forecast/outlook sources and their machine-readable formats.
- Define county, NWS-zone, and marine-zone crosswalks for PA, MD, DE, VA, WV, and DC.
- Agree on each hazard family and the meaning of an outcome.

### Phase 1 — official-source ingestion and storage

- Build the `Future Weather Risk` NiFi processor group.
- Store raw/source metadata and normalized signals without displaying a score.
- Add health/freshness checks and failure routing.

### Phase 2 — transparent rules and internal UI

- Implement Version 1 scores with saved explanations and rule versions.
- Add `api/future_risk.php` and an internal Alert Outlook page.
- Conduct a 30–90 day shadow-mode pilot; do not use it for automated notifications.

### Phase 3 — evaluation and refinement

- Compare every elevated/possible result with actual NWS alerts.
- Tune documented weights and thresholds using pilot evidence.
- Add historical reports and evaluation metrics.

### Phase 4 — public-display decision

- Conduct an operational, legal, and communications review.
- If approved, display only a carefully worded, source-linked outlook summary on the wallboard.
- Keep the internal detailed explanation separate from the public summary.

## Recommended first deliverable

Start with a non-predictive `Official Outlook Monitor` that maps/stores official SPC/WPC/NWS outlook coverage and source freshness. This provides immediate value, creates the training/evaluation record, and avoids overstating certainty. Add transparent local risk scoring only after that monitor is reliable.

## References

- [NWS Watch vs. Warning vs. Advisory](https://www.weather.gov/media/twc/FAguide.pdf)
- [NWS/SPC watches and warnings overview](https://www.weather.gov/media/bou/Mon_WEB_WWA.pdf)
- [Storm Prediction Center](https://www.spc.noaa.gov/)
- [Weather Prediction Center](https://www.wpc.ncep.noaa.gov/)
- [National Weather Service](https://www.weather.gov/)
