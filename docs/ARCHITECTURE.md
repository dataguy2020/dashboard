# Chesapeake Operations Dashboard application architecture

## Design goals

The dashboard keeps public endpoint URLs stable while separating HTTP concerns,
input validation, database queries, and presentation. New endpoint code should be
thin: parse the request, invoke an application or repository method, and return
the result through the shared endpoint runner.

## Runtime layers

### Browser

`index.php` provides the statewide dashboard shell. `assets/dashboard.js` loads
JSON endpoints under `api/` and renders Leaflet layers, operational panels,
charts, filters, and outage playback.

`aacounty/` is a separate county presentation. It should consume the same
application services and repositories as the statewide dashboard when a feed is
shared; county-specific filtering belongs in a repository method rather than in
schema-discovery SQL.

### HTTP endpoints

Files under `api/` are public controllers. Migrated controllers load
`src/bootstrap.php` and use:

- `MarylandEoc\Http\Endpoint` for the standard success/error envelope, request
  IDs, and internal exception logging.
- `MarylandEoc\Http\JsonResponse` for JSON encoding and response headers.
- `MarylandEoc\Http\QueryParameters` for allowlisted request values.

Endpoint controllers must not contain substantial SQL or data-normalization
logic. Existing endpoints that still call `safe_endpoint()` are legacy code and
should move to the shared HTTP layer as they are changed.

### Repositories

Classes under `src/Repository/` own SQL and convert database rows into stable
application data structures. `PowerOutageRepository` is the first migrated
repository and supports:

- Current ZIP metrics.
- Current ZIP GeoJSON payloads.
- Current county metrics.
- Statewide and ZIP outage history.
- Historical ZIP snapshots.

Repositories receive dependencies through their constructors. They do not read
query parameters, emit HTTP headers, or terminate requests.

### Bootstrap and autoloading

`src/bootstrap.php` loads the server-only configuration and registers the
`MarylandEoc\` namespace. `composer.json` declares the same PSR-4 mapping for
environments that install Composer dependencies. The lightweight bootstrap keeps
the application operational on the current server without requiring a generated
`vendor/` directory.

### Database

Apache NiFi and other ingestion processes write external feeds to MariaDB. The
web application uses PDO to read normalized current and historical tables.

The web database account should have `SELECT` access only to the EOC tables or
views needed by repositories. Schema changes must eventually be represented as
version-controlled migrations; database dumps and secrets remain excluded.

## Standard request flow

```text
Browser
  -> public api/*.php controller
  -> shared HTTP/input layer
  -> repository
  -> PDO / MariaDB
  -> normalized repository result
  -> standard JSON envelope
  -> browser renderer
```

## Error contract

Successful migrated endpoints return:

```json
{
  "ok": true,
  "data": {},
  "generated_at": "2026-08-01T08:30:00-04:00"
}
```

Unexpected failures return a generic message and request ID. Detailed exception
information is written to the server log and is not exposed to clients:

```json
{
  "ok": false,
  "error": "Dashboard query failed.",
  "request_id": "0123456789abcdef"
}
```

## Extension rules

When adding or changing a feed:

1. Add request validation to `QueryParameters` only when it is reusable.
2. Put SQL and row normalization in a repository.
3. Keep the public controller limited to dependency construction and invocation.
4. Preserve documented response fields or version the API before breaking them.
5. Add repository and endpoint contract tests with representative database data.
6. Document required tables, indexes, freshness expectations, and failure modes.

## Deployment

GitLab currently validates PHP syntax and deploys the repository through rsync.
The target architecture is an immutable release artifact with automated tests,
pre- and post-deployment readiness checks, and an atomic release switch. See
`docs/DEPLOYMENT.md` for current operational instructions.
