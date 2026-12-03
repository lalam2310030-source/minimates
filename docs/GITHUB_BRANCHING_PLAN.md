# Feature branch integration

F8 uses `feature/admin-dashboard`, based on `develop` after F7 merge PR #9
(`e87680d`). Verified remote: `https://github.com/lalam2310030-source/minimates.git`.
Push only the feature branch and open a PR to `develop`. Do not force-push or
merge automatically. Run full/admin tests, project checks, Blade compilation,
Pint and JS syntax checks. Review authorization, read-only scope, responsive pages
and additive migrations with a database backup before deployment.

See [F8 implementation and verification](ADMIN_DASHBOARD.md). Credentials,
backups, QA context and screenshots remain in ignored private storage.

F8.1 uses `feature/admin-management` from updated `develop` at F8 merge `bd265f6`.
Tracking: [Issue #11](https://github.com/lalam2310030-source/minimates/issues/11).
Push only that feature branch and open the PR against `develop`; request teammate
review and wait for required Actions checks. Do not automatically merge.
Review the additive migration, active-session enforcement, private evidence,
report eligibility and audit atomicity. See [F8.1](ADMIN_MANAGEMENT.md).

F8.2 uses `feature/dispute-management` at merged F8.1 `develop` base `a6364e1`.
Tracking: [Issue #13](https://github.com/lalam2310030-source/minimates/issues/13).
PR target remains `develop`. Review case/participant privacy, evidence access,
versioned transitions, migration safety and preserved F1–F8.1 behavior. Request
teammate review and wait for Actions; do not automatically merge or force-push.
See [F8.2 implementation and verification](DISPUTES.md).
