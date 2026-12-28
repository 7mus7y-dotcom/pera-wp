# Legacy Pera Portal — retired for new development

**Authoritative application:** https://portal.peraproperty.com/ (`7mus7y-dotcom/pera-portal`, `native/`). As of 28 December 2026, all new Portal features, fixes, UI changes and operator-guide revisions belong there. The WordPress plugin is frozen for historical compatibility, data retention and controlled retirement. Do not add new workflows or use WordPress as a parallel stock/sales writer. Only separately authorised compatibility, security, or decommissioning changes may be made here. See [RETIREMENT.md](RETIREMENT.md).

The historical guidance below applies only when an explicitly approved legacy compatibility change requires it.

## Operator training documentation

The canonical operator and AI training guide is [docs/PORTAL-OPERATOR-GUIDE.md](docs/PORTAL-OPERATOR-GUIDE.md). It is written in Turkish, with English UI labels where helpful.

- Review the guide as part of every Portal PR that changes staff-facing workflows, navigation, roles and permissions, onboarding, inventory, imports, floor plans, prices, quotes, reservations, reporting, or troubleshooting. Also review cross-plugin changes that affect these workflows, including CRM authentication.
- Update affected sections in the same PR where possible. If a change has no operator impact, state that explicitly in the PR description. Do not invent UI or live deployment status; distinguish implemented, tested and pending functionality.
- Keep the guide version, review date, source references and examples current. Preserve the distinction between sample data and approved production inventory; do not include confidential customer details or credentials.
- Review the full guide monthly and after major releases even if individual PRs have already updated it. Record the review date and any corrections. Verify high-impact workflows against the deployed Portal and current source documentation.
- The shared ChatGPT training source is a distribution copy; after an approved guide revision, notify the owner to replace it with the merged repository version. Do not assume the shared file automatically updates from GitHub.

These documentation rules do not authorise production actions or expand staff permissions.
