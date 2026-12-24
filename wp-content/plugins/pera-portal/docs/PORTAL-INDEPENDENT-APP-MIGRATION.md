# Pera Portal: independent application extraction (Phase 1)

Decision record and migration backlog — 24 December 2026.
Source baseline: pera-wp main at a69c6111ddc5e345c3a4c268ec73b667ad73fd94 (PR #1817 merged).
Status: source audit and proposed architecture; no production migration, host configuration, credential changes, or operator workflow changes.

## 1. Decision and scope

Move the Portal to a separately deployable application at **portal.peraproperty.com**. This is a DNS subdomain, not a WordPress Multisite subsite. Keep the website and CRM at their current addresses during extraction. A single-site Portal-only WordPress installation is a temporary compatibility and rehearsal environment, not the target product. The target is a standalone web application with its own database, storage, deployment, authentication boundary and tenant isolation. Recommended implementation: Laravel/PHP, MariaDB, a Vue frontend introduced without discarding working viewer code, and the existing Pera UI. Verify supported platform versions and hosting needs when selecting the actual framework release; do not install or deploy framework versions on this documentation branch.

Do not remove the existing plugin, disable existing routes, copy the entire shared WordPress database, introduce bidirectional writes, move PeraCRM, create real user accounts, or change production DNS during this phase.

Commercialisation is a design constraint, not current functionality. The first tenant is Pera Property. Developments and buildings are not tenants. Existing Portal roles are not cross-company isolation. START with a modular monolith and a tenant-aware schema; do not add separate services per module until justified by actual requirements.

## 2. Source audit and evidence

The pinned Git tree contains 159 Portal files (including assets/tests) under wp-content/plugins/pera-portal. Reviewed the entrypoint, bootstrap and PHP runtime sources, the ACF field groups, release and feature documents, packaging and UI tools, Pera Core permission integration, and the real WordPress standalone/restore CI fixtures. This is a repository audit, not a production database inspection or an independent security assessment. Dynamic runtime integrations, configuration, actual row counts, callback registrations, data quality and deployment state require verification in a private environment.

### Existing independence

- includes/bootstrap.php loads plugin-owned features; the ordinary activation path is pera-portal.php.
- includes/capabilities.php permits explicit Portal roles and dedicated_cap mode; reuse_crm is the compatibility default. No direct dependency on the public theme is needed for standalone boot.
- includes/assets/ui.php selects bundled identity.css when the shared Pera UI plugin is unavailable. tools/package.py packages runtime, compiled JS, fonts, templates and ACF definitions. It requires no Node server.
- .github/workflows/plugin-integrity.yml, tools/plugin-checks/office.php and restore.php already exercise an isolated stock-theme WordPress installation without ACF, CRM or shared Pera UI, then restore selected synthetic inventory, quote and uploads into another database/URL. The standalone test is meaningful evidence of compatibility, not proof that all real Portal records and workflows can be migrated. Existing fixtures restore the entire disposable site's database, not a subset of the shared Pera site.
- The related UI source/synchronisation tool depends on sibling pera-ui/assets at build time. A new repository needs a pinned, independently distributed UI release and an equivalent CI check, not references into the website checkout.
- Some current viewer and office code is directly in assets/dist; the small assets/src/js/viewer modules are scaffolding. Preserve the working compiled UI and its corresponding editable source of truth. Inventory which bundles need source extraction before changing their frameworks. assets/src/explorer has its own npm lockfile, Three.js build and tests; retain its MIT notices (Arvea and Three.js) and Montserrat OFL notices.

### Dependency map and replacement

| Area | Current source/evidence | Extraction requirement |
| --- | --- | --- |
| Runtime | pera-portal.php; includes/bootstrap.php; WordPress hooks, WP_Error, WP_Query, wpdb, WP REST requests, template hooks | Keep a WP adapter for the compatibility phase; move domain services behind interfaces, then native route/controller/request validation and repository implementations. |
| Identity | accounts.php; capabilities.php; office.php; Pera Core staff.php, policy.php and workspace.php | Explicit per-tenant membership and application/role/action grants. Reimplement Pera Core route, API, ownership and building guards; a standalone installation without Core must not silently grant broader scope. |
| Website integration | routing/portal-pages.php, frontend/template-routing.php, shortcodes/portal-shortcode.php, suite/channels.php | Keep public website independent. Replace embeds/shortcode/form integrations via explicit link or versioned authenticated API where needed. Audit real published shortcodes and links before cutover. |
| CRM compatibility | capabilities.php calls peracrm_user_can_access_crm in reuse_crm; quote records accept CRM client/deal references | Stop implicit CRM grants on the extracted site. Portal desk tables are already local. Define external identity/reference contracts before synchronising contacts. No shared wpdb or WordPress cookie. |
| Inventory + ACF | includes/cpt/*, inventory/api.php, inventory/stock.php, acf/fields.php, rest/routes.php, rest/unit-search.php, helpers/unit-plan.php | Map CPTs and postmeta to relational records. ACF is optional for some existing paths, but wrappers can return different representations. Preserve typed values, validate raw/ACF and legacy data representations. |
| Geometry and plans | architecture.php, inventory/files.php, helpers/unit-plan.php, assets/src/explorer | Remap floor, unit and attachment IDs inside geometry and hotspots; keep unit-code-to-SVG ID matching, sanitize imported SVG, preserve 2D fallback, distinguish illustrative from measured 3D. |
| Quote and payment | quotes/repository.php, snapshot-service.php, media-service.php, token-service.php, rest/quote-routes.php, payments.php, templates/portal-quote.php | Immutable quote/snapshot repository, copy plan media by content hash, preserve issued terms and references, expiry/revocation semantics, public token ACL and redaction. Keep integer minor units and basis-point rounding. |
| Reservation + contract | reservations/store.php, reservations/routes.php, suite/contracts.php | Preserve transactional unit locking, unique active claim, history and contracts/receipts, stock state and expiry; run real concurrency tests. |
| Sales desk | desk/clients.php, desk/intake.php, desk/routing.php, desk/api.php, suite/{pipeline,visits}.php | Native desk repositories and ownership policies; preserve lead intake deduplication, fingerprints, routing deadlines, appointments, stage history, assignments, consent and referral protections. |
| Other office features | suite/core.php, suite/{performance,presentation,setup,channels}.php | Split heterogeneous office records by kind with a versioned payload migration. Preserve aggregate reports, branding/language, delivery idempotency, guest access and expiry. |
| External delivery | suite/channels.php, desk/intake.php, office-api.php | Inventory registered Meta/WhatsApp callbacks, web form and service-authenticated intake, outbound mail and provider delivery statuses. Stage with delivery disabled; cut over credentials, signed callbacks and idempotency keys deliberately. |
| Platform | cache/nocache.php, assets/enqueue.php, WordPress options/cron/upload/media | Native private cache controls, versioned assets, jobs and media storage. Do not copy global WP configuration, unrelated options or credentials. |

## 3. Data inventory (known from source)

This is the minimum export boundary, not an instruction to export production data. Use a staging clone and a read-only inventory before designing transfer. Resolve the real table prefix and blog/installation context; never assume wp_. A shared site contains unrelated website and CRM data. Do not use the dedicated-site full-backup restore command on it.

### WordPress post data

| Record type | Source relationships and required contents |
| --- | --- |
| pera_development | Name/status, stable source ID; parent for buildings. |
| pera_building | _pera_development (may be absent in legacy standalone stock), building ACF/meta, _pera_architecture, _pera_payment_rules, _pera_payment_options, _pera_show_media, _pera_show_pins, inventory history. |
| pera_floor | building, floor_number, floor_svg attachment or _pera_office_svg inline geometry, metadata and history. |
| pera_unit | floor, unit_code, unit_type, net_size, gross_size, price/currency/status, unit_detail_plan, _pera_* search attributes, _pera_inventory_event (repeatable), _pera_contract, presentation media. |
| pera_quote | All _pera_quote_* metadata, reference, issuer, source IDs, optional desk client and external CRM references, immutable payload_v1, contact/redaction fields, copied plan attachments, dates, status, token. |
| attachment | Only the Portal-referenced source and copied assets, including brand logo/sign-in image, floor and apartment plans, geometry photos/hotspots, quote assets, and permitted presentation files. Original MIME/size/checksum, references, derivatives and access classification. |

Read the actual ACF JSON, meta accessors and stock columns as the schema contract. Keep unknown keys in a restricted versioned migration staging area until explicitly mapped; never silently drop or cast unknown fields. WordPress IDs can collide across source sites and are used inside JSON/serialized values. Introduce stable public IDs or an explicit legacy ID mapping scoped by source and entity type, not global string replacement.

### Plugin-owned SQL tables

| Logical table suffix | Domain and references |
| --- | --- |
| pera_desk_clients | Advisor WP user ID; stage, contact channels, shortlist JSON containing unit references, revision and timestamps. |
| pera_desk_activity | Client and actor, event kind, note, due/completed/created timestamps (includes tasks/appointments). |
| pera_desk_profiles | Client-keyed JSON requirements, consent and attribution; client=0 is the transaction sentinel, not a contact. |
| pera_desk_enquiries | Client/actor/reviewer, delivery request_key, fingerprint and payload, receipt/review timestamps; client=0 can mean unresolved review. |
| pera_desk_responses | Enquiry/client, assigned advisor, routing pool and reason, deadline/escalation/transfer/retry/reply timestamps and actors. |
| pera_portal_reservations | Unit/building/floor/actor/advisor, linked previous_id, client_ref, unit code, active live_unit uniqueness, event/status, price/deposit amounts, currency, receipt/reason and times. Preserve null active key semantics and actual effective expiry. |
| pera_office_records | kind, owner, subject, state, unique (kind,lookup_key), JSON payload, revision and timestamps. Observed kinds include visit, agreement, referral, dispatch, delivery, contract, spend, weekly. Interpret owner/subject/payload IDs by kind; preserve unknown kinds for review. |

Source: desk/clients.php, desk/intake.php, desk/routing.php, reservations/store.php and suite/core.php. Extract actual table definitions, indexes, counts and orphan relationships on the clone. Reconcile with this minimum inventory. Do not infer real activity from schema alone.

### Other state

- Portal-owned operational options: pera_office_brand, pera_office_language, pera_followup_hours, pera_response_settings, pera_portal_hold_hours. Schema/version options are migration context, not native settings. WP permalink, timezone and date/time format need an explicit mapping.
- Staff records: WP role memberships and per-user grants, Pera Core site-specific _pera_staff_v1_* records, permission history, building scopes, routing roster and staff identity/assignment references. Export only needed staff data with approval, not public leads or password hashes, sessions or reset tokens. Include former actors as historical references. Do not auto-convert all legacy roles into new grants.
- Scheduled jobs: pera_portal_expire_holds (every 5 minutes), pera_response_tick (every minute), pera_weekly_report (daily hook). Determine actual scheduler and last success; do not copy WP cron blobs. Reimplement with one active worker per task/tenant, retry and locking.
- Transients include presentation sessions and form throttles. Short-lived guest sessions must expire/revoke at transition, not be migrated as durable ordinary records. Explicitly notify staff if active sessions will end.
- wp-config/server environment: PERA_PORTAL_ACCESS_MODE, PERA_PORTAL_ACCESS_CAP, PERA_PORTAL_INTAKE_ADVISOR, PERA_PORTAL_CHANNELS; inventory settings without secret values. Rotate/transfer credentials through secure hosting secret management, not source control or migration reports.
- Web assets may include external HTTPS URLs. Review reachability, ownership, cross-origin controls, expiry and access classification; do not crawl third-party private URLs or assume permission to copy external files.

## 4. Target architecture and source ownership

Proposed bounded modules: Identity & tenancy; Developments & inventory; Media & geometry; Pricing; Quote issuance; Reservations & contracts; Sales desk & activities; Channels & routing; Reporting & presentation; Integrations. Use one deployable application initially, with separate modules and explicit service/repository boundaries. Keep PHP domain logic where it is independent of WordPress, adopt Vue incrementally with compatible viewer APIs instead of rewriting Three.js/SVG interactions in the first pass.

Data authority:
- Portal owns inventory and its availability, prices and sales office snapshots, reservations, contracts, desks/activities and office-specific records.
- Website continues to own marketing property listings and public content. Link to Portal inventory through an explicit publication/projection contract, not a shared database. Never expose unpublished or tenant-private stock by default.
- PeraCRM continues to own its existing client/deal records and its own notes/tasks. Portal clients are currently a distinct dataset. For linked clients, record stable external CRM IDs and agreed source ownership per synced field. A Portal-only or future third-party tenant must function with no PeraCRM connection. Do not merge contacts automatically by phone/email or let one system overwrite the other's consent/assignments.
- Authentication service: use standards-based OIDC with a vetted provider when central identity is introduced, application-specific sessions, no broad parent-domain auth cookie. Portal validates tenant membership, application permissions and row scope server-side; login alone is never authorisation. Include revocation/pausing, manager vs advisor access, building scopes, developer aggregate-only views and specialist roles. Preserve staff access in the existing website until explicit mapping is tested. Account transfer/reset requires owner approval.

Multi-tenancy: every tenant-owned entity, including child and junction tables, jobs, media and event/outbox records, has tenant scope with composite foreign/unique constraints where applicable. Scope queries at repository and service boundaries; never trust tenant IDs sent by clients. Use tenant-prefixed or private media keys, cache keys and job payloads. Cross-tenant access tests must cover direct guessed IDs, filtered lists, mutation, exports, aggregate reports, tokens, media, retries, and admin controls. Platform admins are distinct from tenant administrators; privileged access is auditable. A future dedicated deployment is possible but not a requirement for the initial Pera tenant.

API: design a versioned API spec and integration tests before switching routes. Preserve current shapes as compatibility adapters where feasible (/floor, /units, /floors, /architecture, /unit-search, /comparison, /quotes, /reservations, /clients, /lead-intake, /routing, /responses, /office/*, /meta-webhook, /screen). Current /wp-json/pera-portal/v1 paths are WordPress-specific. New application routes must not depend on WordPress. Integration calls use service-scoped auth and explicit contract validation, replay/idempotency, failure/retry and audit policies. Never rely on CORS as an authorization boundary.

## 5. Phased implementation and exit criteria

Each phase is its own reviewable PR/task. No phase is production-approved merely because it is listed here.

| Phase | Deliverable | Exit gate |
| --- | --- | --- |
| 1 — extraction audit | This source audit, count-only staging inventory utility and baseline CI check; record unknowns | Source audit reviewed; staging audit privately run; actual data manifest and platform decisions reviewed before extraction. |
| 2 — repository separation | Private pera-portal repository using an agreed pinned history/subtree export; portable standalone plugin package, build assets and tests; signed source baseline | Reproducible build from fresh checkout with no website/CRM/Core source tree; stock theme install, both auth modes as relevant, UI and restore tests. Keep main repo as production source until cutover, with explicit sync policy and no divergent simultaneous edits. |
| 3 — compatibility rehearsal | Isolated test hostname and dedicated WP database/storage, local accounts with least privilege; dry-run allowlisted exporter/importer | Never copy whole shared database. ID/reference/media reconciliation, no outbound callbacks, no shared cookies, no production DNS change. Real representative data only on privacy-approved secured staging. |
| 4 — native foundation | New Laravel application in separate repo, native migrations, tenant membership, admin and staff access, CI, secrets, job worker and API skeleton | Two synthetic tenants cannot read or mutate each other's data; native backup/restore tests; threat-model review. Decide supported PHP/framework versions and hosting prerequisites first. |
| 5 — inventory & presentation | First vertical slice: development/building/floor/unit, prices, plan import/media, existing interactive 2D/3D viewer and search/comparison | Same inventory and units selected, equal pricing/formatting, correct plans and validated geometry; regression desktop/touch/mobile, dark/light, uploads and permission tests. |
| 6 — business workflows | Quote snapshots/tokens, reservation state/events, contract/ledger/payment plans, sales desk, visits, appointments, pipeline, lead routing, reports/presentation | Exact cent-level and per-currency reconciliation, concurrent hold tests, reissue/revocation/expiry, role tests, consent and history, no real sends. Maintain explicit feature parity checklist against operator guide. |
| 7 — integrations | Identity boundary, CRM reference link and website projection, mail/Meta/webhooks on test provider accounts | Auth and signed callback tests, replay/idempotency, dedupe, failure/resume behavior, no private PII leaking to website or public quotes. |
| 8 — shadow validation & cutover | Private staging, immutable export and import ledger, reconciliation report, reviewed rollback and operational incident plan | Feature parity, production-like representative performance, backup restore, tenant/security/permissions QA, and owner sign-off. One writer only. |
| 9 — final removal | Route old links safely, retire compatibility code and WP Portal after observation | No old jobs/hooks accepting writes; old quote links resolve or fail closed appropriately; retained restricted backup, operator guide revision and shared training source refreshed. |

### Migration and cutover mechanics

1. On a disposable secured clone, run the count-only audit and privately inspect actual distinct keys, formats, relationships, record kinds, staff and active callbacks. No raw customer data in Git, ticketing or chat. Agree a portable export manifest with schema version, source site identity, counts, checksum and import batch ID.
2. Create an allowlisted exporter with paths, sizes/checksums, object IDs and relationships for the defined records. Resolve duplicate meta keys, ambiguous or broken references into an exceptions report; do not invent missing units, silently skip records or reprice historic quotes. Keep source copies encrypted, access-controlled and retention-limited.
3. Dry-run import to a separate DB with referential integrity validation. Re-run idempotently, preserving old/public links through a mapping. Reconcile all table/record counts and approved exceptions, active reservations, quote status/expiry, contract/receipt ledger sum per currency, dates, scoped advisor records and media checksums. Keep references to legacy source IDs without recycling them as unscoped native primary keys.
4. Test old and new public quote snapshots (revoked/expired must remain revoked/expired), redirect design, authenticated API routes and embedded links. If retaining old quote URLs, use a tightly scoped resolver on the old hostname or compatible route; treat tokens as bearer secrets and never expose them in logs. Do not blanket-redirect legacy POST/webhook/API traffic to a new service.
5. Stop writes and pause old jobs/inbound/outbound delivery at the agreed maintenance window. Take a verified backup, transfer final consistent delta, reconcile, then enable new writes/jobs/integrations; do not run two reservation writers or two delivery processors against the same office.
6. Reversal before new writes: restore old routes and resume one old scheduler/writer after verification. After new writes: rollback requires a tested reverse/reconciliation procedure or a forward fix; blindly switching to a stale old database loses bookings/receipts. Choose recovery point and acceptable downtime with owner before approving cutover. Keep the shared website and CRM online throughout where feasible.

## 6. Hosting and decisions before the next phase

Use portal.peraproperty.com only for approved production cutover; choose an isolated, private staging host first. A separate cPanel document root and DB/user can support a compatibility trial if resources and isolation are suitable. Prefer separate account/container or VPS for the native app so public website compromise/deploy does not automatically affect Portal, and ensure persistent queue/scheduler workers, TLS, uploads, backups/restore, observability, logging redaction and secret handling. Review current provider limits, runtime, process supervision, storage and backups before selecting the production host. No infrastructure has been provisioned.

Owner decisions: approve a private repository destination (suggest pera-portal), decide whether first staging can use a synthetic inventory vs a restricted clone, agree data ownership for CRM contacts, select future central identity provider, approve tenant isolation design/workflow and cutover window. Phase 2 can proceed with synthetic data without touching live systems once repository destination/access is settled.

### First read-only staging check

The accompanying tools/plugin-checks/portal-extraction-inventory.php emits counts and presence flags only (no row values, IDs, URLs, account names, contact data, token or configuration values). Run from a **disposable secured clone**, not production; skipped normal plugins/themes reduce load-side effects but MU plugins may still boot. Use an appropriately restricted connection and private output directory. The diagnostic queries the selected site database prefix. It reports known table presence, per-CPT counts, published inventory relationships, plan metadata coverage and office record kinds; it does not prove migration completeness, scan actual uploaded files, or export records.

    PERA_EXTRACTION_AUDIT=1 wp --skip-plugins --skip-themes eval-file /path/to/portal-extraction-inventory.php > /private/portal-extraction-counts.json

On multisite a site must be explicitly selected (the initial extraction plan assumes a single-site deployment; investigate any network identity/data dependencies independently). Keep output private even though it is count-only. Confirm table presence and published broken-link counts, investigate gaps including legacy unassigned buildings and missing plan metadata rather than fixing them blindly. Add the verified environment inventory to the internal migration workstream (not raw data in the public repository). The CI sample runs against an isolated synthetic site, not the live database.

No changes to current staff-facing workflows, operators or guide version in Phase 1. Review and update the Turkish operator guide when deployment, navigation or operational behavior changes.
