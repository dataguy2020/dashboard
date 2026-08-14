# MASTER CODEX PROMPT — Chesapeake Operations Dashboard

You are implementing the Chesapeake Operations Dashboard in the supplied existing application.

## Files provided

1. `dashboard-source.tar.gz` — existing application source code. **This file must be added to this handoff before implementation begins.**
2. `schema.sql` — authoritative database schema.
3. `dashboard-target-current.png` — visual/layout target.
4. `CODEX_IMPLEMENTATION_SPEC.md` — authoritative functional and technical implementation specification.
5. `HANDOFF_README.md` — handoff instructions and required workflow.

## Primary instruction

Read `CODEX_IMPLEMENTATION_SPEC.md` completely before modifying code.

The SQL schema is authoritative for available data. The mockup is authoritative for the intended visual layout, not for sample numbers or unsupported data fields.

### Hard exclusions

- Do not use any `disney_*` table.
- Do not implement or require the existing Disney/dashboard authentication system.
- Do not use `dashboard_users`, `dashboard_roles`, `dashboard_user_roles`,
  `dashboard_permissions`, `dashboard_role_permissions`,
  `dashboard_user_theme_preferences`, or `dashboard_audit_log` for normal
  Chesapeake dashboard operation.
- Do not fabricate data, metrics, fields, APIs, map relationships, counts, or timestamps.
- Do not hard-code sample values shown in the dashboard image.

## Required working method

### 1. Audit before editing

Inspect the existing source and report:

- application stack and entry points
- database access layer
- current API/endpoints
- JavaScript/CSS framework
- charting library
- mapping library
- current dashboard page structure
- configuration/environment loading
- current refresh behavior
- reusable components
- deployment assumptions

Then inspect `schema.sql` and confirm every table and field used by the new dashboard.

### 2. Produce a data mapping before broad implementation

Create a mapping with:

- UI component
- source table(s)
- source column(s)
- calculation
- "Current" semantics
- historical semantics
- endpoint that will supply the component

Explicitly identify mockup elements that are not supported by the schema.

In particular, do not implement "Customers Out by Utility" because the supplied outage tables do not contain a utility/company dimension. Replace it with the schema-supported panel specified in `CODEX_IMPLEMENTATION_SPEC.md`.

### 3. Implement incrementally

Implement in this order:

1. shared shell/header/sidebar/responsive layout
2. read-only backend/API layer
3. Overview KPI row
4. Overview operational panels
5. Weather & Alerts
6. Power Outages
7. Road Closures
8. Rivers & Water
9. Airports
10. Gas Prices
11. News
12. Historical Data
13. Maps
14. Reports
15. responsive/mobile refinements
16. validation and QA

Preserve existing working ingestion and unrelated applications.

### 4. Current mode

The upper-right selector must default to `Current`.

`Current` means the latest known operational state of each data source, not every record created today.

Follow the exact per-domain semantics in `CODEX_IMPLEMENTATION_SPEC.md`.

### 5. Data correctness

For every major KPI and chart:

- identify the SQL used
- ensure aggregation grain is correct
- avoid double counting
- preserve null/unknown semantics
- expose actual source-observation timestamps
- never substitute a UI refresh timestamp for a source timestamp
- never replace an API failure with a false numeric zero

### 6. Refresh behavior

Default auto-refresh: 10 minutes.

Implement:

- manual refresh
- auto-refresh on/off
- AJAX/fetch updates without full-page reload
- prevention of overlapping duplicate requests
- loading, empty, error, and stale states
- retention of last successfully loaded data if a later refresh fails

### 7. Responsive target

The supplied image is the desktop visual target.

The application must also work at approximately:

- 320px
- 375px
- 390px
- 430px
- 768px
- 1024px
- 1280px
- 1440px
- 1920px

No page-level horizontal scrolling on normal mobile widths.

### 8. Security

Use prepared statements for user-controlled filters, output escaping, bounded date ranges and result sets, safe external links, safe HTML handling, no secret exposure, and no raw stack traces/database errors in production.

Do not weaken existing server security.

### 9. Validation

Before declaring completion:

- compare each major KPI against a direct SQL query
- test empty data
- test stale data
- test DB/API failure
- test mobile/tablet/desktop
- test Current and historical selectors
- test manual and auto refresh
- test maps
- test charts
- run relevant lint/syntax/unit/integration checks
- report exactly what passed and failed

## Required final response from Codex

At completion provide:

1. concise implementation summary
2. exact files created
3. exact files modified
4. database tables used
5. database tables deliberately excluded
6. API/endpoints created or changed
7. SQL migration(s), if any
8. KPI validation SQL
9. tests/checks run and results
10. responsive viewport results
11. security review findings
12. known limitations
13. mockup elements changed due to schema limitations
14. deployment instructions
15. rollback instructions

Do not claim completion if a critical page, endpoint, data calculation, responsive state, or validation step remains untested.
