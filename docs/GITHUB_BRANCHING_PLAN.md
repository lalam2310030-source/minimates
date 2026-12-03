# Feature branch integration

F8 uses `feature/admin-dashboard`, based on `develop` after F7 merge PR #9
(`e87680d`). Verified remote: `https://github.com/lalam2310030-source/minimates.git`.
Push only the feature branch and open a PR to `develop`. Do not force-push or
merge automatically. Run full/admin tests, project checks, Blade compilation,
Pint and JS syntax checks. Review authorization, read-only scope, responsive pages
and additive migrations with a database backup before deployment.

See [F8 implementation and verification](ADMIN_DASHBOARD.md). Credentials,
backups, QA context and screenshots remain in ignored private storage.
