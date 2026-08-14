# PRE-CODEX CHECKLIST

Complete these items before asking Codex to implement the dashboard.

- [ ] Add the current working source archive as `dashboard-source.tar.gz`.
- [ ] Confirm the source archive is the version currently deployed or the version you want modified.
- [ ] Remove production credentials, passwords, tokens, private keys, and secrets from the archive.
- [ ] Keep safe example configuration such as `config.example.php` or `.env.example`.
- [ ] Include the existing dependency manifests and migration files.
- [ ] Confirm `schema.sql` matches the database structure Codex should target.
- [ ] Confirm `dashboard-target-current.png` is the desired visual target.
- [ ] Confirm the dashboard should default to `Current`.
- [ ] Confirm Disney tables/features are out of scope.
- [ ] Confirm authentication/user/role/permission functionality is out of scope for normal Chesapeake dashboard use.
- [ ] Make a backup or Git commit of the current application before letting Codex modify it.
- [ ] Run Codex in a branch rather than directly against the production branch.
- [ ] Make a development database available for validation, or be prepared to supply a sanitized fixture.
- [ ] Do not give Codex production credentials unless your environment explicitly manages them through secure secrets outside the repository.
- [ ] Paste `MASTER_CODEX_PROMPT.md` into Codex.
- [ ] Require Codex to read `CODEX_IMPLEMENTATION_SPEC.md` before broad changes.
- [ ] Require SQL validation for every major KPI before accepting the implementation.
- [ ] Require desktop, tablet, and mobile testing before accepting the implementation.
