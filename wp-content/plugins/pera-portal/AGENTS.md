# Portal development instructions

## Operator training documentation

The canonical operator and AI training guide is [docs/PORTAL-OPERATOR-GUIDE.md](docs/PORTAL-OPERATOR-GUIDE.md). It is written in Turkish, with English UI labels where helpful.

- Review the guide as part of every Portal PR that changes staff-facing workflows, navigation, roles and permissions, onboarding, inventory, imports, floor plans, prices, quotes, reservations, reporting, or troubleshooting. Also review cross-plugin changes that affect these workflows, including CRM authentication.
- Update affected sections in the same PR where possible. If a change has no operator impact, state that explicitly in the PR description. Do not invent UI or live deployment status; distinguish implemented, tested and pending functionality.
- Keep the guide version, review date, source references and examples current. Preserve the distinction between sample data and approved production inventory; do not include confidential customer details or credentials.
- Review the full guide monthly and after major releases even if individual PRs have already updated it. Record the review date and any corrections. Verify high-impact workflows against the deployed Portal and current source documentation.
- The shared ChatGPT training source is a distribution copy; after an approved guide revision, notify the owner to replace it with the merged repository version. Do not assume the shared file automatically updates from GitHub.

These documentation rules do not authorise production actions or expand staff permissions.
