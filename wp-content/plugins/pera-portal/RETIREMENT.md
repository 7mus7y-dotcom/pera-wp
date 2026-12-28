# Legacy WordPress Portal — retirement status

**28 December 2026 — retired as a development target.** The standalone Laravel Portal at https://portal.peraproperty.com/ (repository `7mus7y-dotcom/pera-portal`) is the sole target for new work and authoritative operational inventory/sales. The legacy plugin is retained for historical data, migration evidence, legacy links and a controlled rollback. Do not create, edit, reserve, quote or delete stock in the legacy Portal after native cutover. Trello Portal tasks must target the standalone app. Legacy WP PR #1842 added a development archive action in error; Trello #331 targets the native implementation instead.

This change is documentation and repository governance only. It does **not** deactivate the plugin, change route behavior, remove tables/posts/media, or authorise deletion of production records.

## Controlled decommissioning checklist

1. Confirm the native workspace is authoritative, its stock/reconciliation acceptance and backups are current, and necessary jobs, storage, and sign-in work independently of WordPress.
2. Inventory consumers of the WP plugin, including Pera Core workspace launcher and preferred-start routing (currently dependent on `pera_portal_user_can_access` and local `/portal/`), WordPress staff grants, any CRM or theme links, cron jobs, imports, integrations, public quote/watch URLs, and saved bookmarks. Check legacy link and quote expiry semantics; do not blindly redirect tokenized URLs or expose private data.
3. Move ordinary staff entry points to the standalone HTTPS app, which enforces its own access via Identity/local recovery; keep WordPress public client accounts and CRM/Website access independent. Test permitted and denied users and preferred-start behavior without the legacy plugin. Preserve necessary approved read-only legacy links or provide an explicit migration/expiry plan.
4. Capture verified backups (database, uploads/private files, configuration and plugin version), inventory export/reconciliation, and rollback steps. Retain historical audit data with appropriate access.
5. On staging, disable the plugin only after link and dependency checks; verify public Website, CRM, Manage, My Workspace, native Portal and live-link compatibility. Check scheduled actions and rewrite behavior. Address blockers without adding new legacy Portal functionality.
6. With owner approval and a scheduled cutover, deactivate on the intended WordPress installation, verify all affected routes and jobs, and record the outcome. Do not uninstall or purge data as part of deactivation. Keep a recoverable backup and a documented recovery procedure that does not reintroduce dual writers.

Track retirement separately from new standalone feature work. No production action is implied by this file.
