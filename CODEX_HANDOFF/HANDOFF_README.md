# Chesapeake Operations Dashboard — Codex Handoff

This folder is intended to be given to Codex together with the existing dashboard application source code.

## What is included

- `MASTER_CODEX_PROMPT.md`  
  The prompt to paste into Codex when starting the implementation.

- `CODEX_IMPLEMENTATION_SPEC.md`  
  The detailed implementation specification. This is the primary requirements document.

- `schema.sql`  
  The supplied database schema. It is the authority for available tables and fields.

- `dashboard-target-current.png`  
  The visual target for the new dashboard. The top-right dashboard mode is `Current`.

- `PRE_CODEX_CHECKLIST.md`  
  Checklist to complete before starting Codex.

- `FILE_MANIFEST.txt`  
  File inventory and SHA-256 hashes.

## One required file that must still be added

Add the existing application source archive to this folder as:

`dashboard-source.tar.gz`

The source archive should contain the current working application that Codex will modify.

Do not provide database passwords, API secrets, TLS private keys, production `.env` files, or other credentials inside that archive.

If the source archive currently contains secrets, make a sanitized copy first.

## What to give Codex

Give Codex the entire folder or ZIP:

`CHESAPEAKE_DASHBOARD_CODEX_HANDOFF.zip`

after adding `dashboard-source.tar.gz`.

Then paste the full contents of `MASTER_CODEX_PROMPT.md` into Codex.

## Recommended source archive contents

Include all source-controlled application files required to build/run the dashboard, for example:

- PHP/backend source
- frontend HTML/templates
- CSS
- JavaScript
- application assets
- API routes/controllers
- reusable includes/components
- dependency manifests
- safe example configuration files
- web-server/app configuration that is part of the project
- existing README/deployment documentation
- migration files

Do not include:

- database data dumps unless specifically needed
- credentials
- private keys
- access tokens
- production session data
- large log directories
- caches
- `node_modules`
- generated dependency/vendor directories if they can be restored normally
- unrelated backups

## Database data

Codex does not need a full production data dump to understand the schema.

For implementation testing, one of these should be available:

1. access to the development database containing representative data; or
2. a small sanitized fixture/sample dataset.

If Codex runs in the repository but cannot reach the development database, consider supplying a small sanitized test fixture later.

## Important scope

The new Chesapeake dashboard excludes:

- all `disney_*` tables
- Disney features
- dashboard authentication/account-management features
- the existing user/role/permission subsystem for normal dashboard access

The supplied implementation spec contains the exact exclusions and accepted data sources.

## Visual target versus data source

The image defines the desired layout and appearance.

The schema defines what data can truthfully be shown.

If the mockup shows a metric unsupported by the schema, Codex must replace it with a supported metric rather than fabricate data.
