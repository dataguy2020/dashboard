# Future work

## Maven Java WAR migration

The dashboard can be migrated from PHP to a Maven-based Java WAR application while preserving the existing browser UI and operational behavior.

### Target architecture

- Package a Java 21 application as a WAR and deploy it to Tomcat 10.1 or later.
- Use Spring MVC for HTTP endpoints, Jackson for JSON, and JDBC or Spring JdbcTemplate for MariaDB access.
- Place the existing HTML, JavaScript, CSS, logos, JSON, and GeoJSON files under the WAR web resources. The Leaflet and Chart.js UI can remain substantially unchanged.
- Convert the statewide and Anne Arundel County PHP pages into static HTML or Java-rendered views.

### Backend conversion

1. Create the Maven project layout, `pom.xml`, WAR packaging configuration, and external-Tomcat startup configuration.
2. Replace `config.php` with environment-based configuration, a protected properties file, or a Tomcat JNDI datasource. Continue using a read-only MariaDB account.
3. Port each `api/*.php` endpoint to a Java controller, service, and repository. Preserve SQL semantics, data normalization, and operational-impact calculations.
4. Preserve the current response envelope (`ok`, `data`, and `generated_at`) and field names so the existing `assets/dashboard.js` can operate without a frontend rewrite.
5. Initially retain the existing endpoint paths, including `.php` suffixes (for example, `/api/overview.php`), then optionally introduce cleaner API paths after compatibility is proven.

### Quality and deployment

1. Add unit tests for calculations and data transformations, plus integration tests for endpoint contracts and repository queries.
2. Add a version-controlled database schema baseline and migrations using Flyway or Liquibase. The current database schema is external to this repository.
3. Update CI/CD to run Maven compilation and tests, package the WAR, deploy it to Tomcat, and verify the health endpoint.
4. Deploy the Java application at a parallel context path first, compare JSON responses and dashboard behavior with the PHP system, then switch production traffic after validation.

### Scope notes

- The MariaDB database and external ingestion processes, including NiFi, can remain separate from the WAR migration.
- The main migration effort is backend parity across the roughly 20 JSON endpoints for outages, alerts, aviation, rivers, roads, fuel, and ZIP geography. The current frontend is comparatively straightforward to retain.
