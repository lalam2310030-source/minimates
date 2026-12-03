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

F8.3 uses `feature/admin-payments` from confirmed merged F8.2 PR #14 on `develop`
at `b70ac16ef4dd9fa2cda303bf31e0cc4a8fe9e364`. Target `develop` with title
`feat(payments): implement F8.3 simulated payments and financial administration`.
Review exact-cent calculations, simulation-only wording, current locking reads,
refund approval/execution separation, payout holds, composite FKs and audit/journal
atomicity. Run full project checks plus isolated MariaDB races and responsive
browser scenarios. Push only the feature branch, request teammate review and wait
for Actions; no force-push or automatic merge. See [F8.3 report](PAYMENTS.md).

F8.3.1 starts on `feature/admin-payments` at `7cf75ab` while PR #15 awaits review.
`feature/minipay-payment-upgrade` is explicitly stacked on that commit; its requested
`develop` PR includes the prerequisite until #15 merges. Review the upgrade against
its F8.3 parent. Normal integration is authorized only after repository checks and
required human/dependency approvals. Leave the PR open while review is pending;
never bypass protection or change `main`. See [F8.3.1](MINIPAY.md).
