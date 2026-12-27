# Pera Core 0.4 — access and portability audit

Reviewed main at 16b0edd5 on 21 December 2026. This is a source review and a diagnostic plugin. Production roles, configuration overrides, network membership, redirects and active plugins require site verification. Core registers a dedicated read-only base role. Application grants and login routing apply only to dedicated staff accounts. Existing accounts are never automatically enrolled. Administrators can explicitly enroll eligible single-role staff through Manage; protected and specialist accounts remain unchanged.

## Run the inventory

On a staging copy with the normal plugins loaded, activate pera-core and run these commands from the WordPress root. Use --url on multisite to select each relevant site. Restrict the output to administrators.

    wp pera-core audit
    wp pera-core audit 123

The first scans site users in batches and lists staff candidates. The second checks a single numeric site user ID, including clients or leads. No names, contact details or tokens are printed. Dashboard capability alone says nothing about permission to edit posts or listings. Special-purpose Portal roles can have separate screens without general entry. An unavailable helper means that integration could not be evaluated. Direct/admin includes capability grants supplied by other plugins. Quote preview follows the current PHP logic without impersonation. User-specific filters or multisite context can change results, so confirm with staging accounts. This is a site-level snapshot, not proof of record access.

## Original findings and migration considerations

Paths below are relative to wp-content/plugins unless specified.

| Area | Current behaviour and evidence | Next change |
| --- | --- | --- |
| Website | pera-manage/pera-manage.php grants pera_access_manage_dashboard to administrators, managers and employees. The hub links to native editors. | Separate hub access from website management. Check actual WordPress post type capabilities and direct editor URLs independently. |
| CRM | peracrm/inc/helpers.php accepts manage_options or edit_crm_clients, edit_crm_leads or edit_crm_deals. Its staff lists also depend on role slugs. inc/roles.php provisions reporting, management and campaign capabilities. | Preserve assignment eligibility separately from module permissions. Map each action and ownership check before allowing individual exceptions. |
| Portal | pera-portal/includes/config.php defaults to reuse_crm. includes/capabilities.php can grant entry and quote creation through CRM. Call centre and specialist routes have separate checks. includes/accounts.php defines seven roles. | Review both via CRM columns before switching to dedicated_cap. A direct entrant may still depend on the CRM for quotes. Preserve intentional access explicitly and review special routes independently. |
| Public accounts | peracrm/inc/services/user_membership_service.php protects staff including Portal roles from lead assignment. Multisite discovery includes Pera domains and supports a configured target blog. | Test a different domain with an explicit CRM target. Cover staff, client and lead registration and login before moving role logic. |
| Login | Portal accounts filters login redirects at 20 and Manage at 99. The child theme inc/modules/login.php also routes signed-in visitors and brands login. | Centralise destination selection later. Preserve authorised internal links, specialist destinations, reset flows and public accounts. |
| UI | peracrm/inc/frontend/routing.php resolves templates and integrates with a theme menu. inc/frontend/assets.php supports shared and bundled UI. The plugin-integrity workflow checks pera-ui bundles and Portal restoration. | Keep pera-ui and its fallbacks. Avoid a theme dependency or a second design system in Core. |
| Data | CRM schema and campaign upgrades use target-blog context. Portal architecture uses post metadata linking units, floors and buildings. includes/reservations/store.php uses a prefixed reservations table. | Before moving data, inventory all tables, posts, owners, attachments, options, schedules and foreign IDs. Test restore with remapped IDs and reconcile counts and assignments. |

## Deployment and verification

Publish matching versions of peracrm, pera-portal and pera-manage before activating pera-core. Core owns /login/ and /workspace/. Reserve these routes and bypass full-page caching on them, /manage/, /portal/ and /crm/. Retain the usual public client sign-in. For single-plugin installations update the relevant companion plugin before provisioning any dedicated staff accounts.

1. Activate Core on staging. Existing administrators and customer accounts do not need migration. Confirm that Manage → Users & access is available only to a dashboard administrator.
2. Open Manage → Users & access → Staff accounts. Use **Add user** to create a disposable single-site staff user with a unique work email (the underlying username is generated; staff can sign in with their email). Search by name, email or username and filter by account status. On multisite assign the dedicated site role in WordPress first. Administrators, the current operator, public accounts, mixed roles and direct capability grants are protected. Existing ordinary staff appear in the directory; eligible legacy staff can be explicitly enrolled with the same user ID.
3. Load a template and adjust application, module and action checkboxes. Selected actions with both parents enabled are copied into the account. Saving a template never mutates existing accounts. Save each account separately. Reload after a stale-form warning.
4. Account creation activates the selected grants. Send setup link separately for WordPress password setup. Verify delivery in a controlled mailbox. Email acceptance does not confirm delivery. Network-wide password reset and force logout require network administrator authority.
5. Use /login/ and exercise password recovery, existing authentication extensions, direct links and /workspace/. One available application opens automatically. With more than one, staff can choose a preferred start page. Application links still require access to their destination.
6. Test direct requests with a second non-admin account, a second building and an unassigned client. Verify legacy accounts, the client portal, mobile navigation, staff logins and role protection after signing out and back in. Test each plugin independently with a stock theme before moving sites.

### Enrolling existing staff

On a single-site installation, an administrator can enroll an account with exactly one of the employee, manager, Portal Employee, Portal Manager or Portal Administrator roles, provided there are no additional direct capability assignments or existing Pera staff permission records. Open the account, explicitly select permissions and acknowledge replacement of the previous role. This is not a one-to-one migration: broad legacy manager access, Portal-specific workflows and prior role-based capabilities may no longer be available. Record ownership remains linked to the same user ID. All sessions end on successful enrollment; the user signs in again using the existing credentials. Test the intended workflow on a staging copy with a disposable account before enrolling real staff. Public accounts, WordPress administrators, network users, reception/call centre/external agent/developer roles and mixed/custom grants cannot be enrolled here. A failed role verification requires an administrator to review the account before retrying.

Managed accounts support display name updates. Work email and underlying username changes are intentionally outside this workflow to avoid accidental identity changes and shared-account effects. Password setup and resets use the existing WordPress email flow.

## Live controls and boundaries

| Area | Behaviour |
| --- | --- |
| CRM | Clients → View is required. Staff receive the CRM employee baseline, constrained by page, admin-post, AJAX and REST checks. Existing record ownership rules apply. Client editing covers profiles, notes and portfolios. Pipeline editing includes status and deal changes. Bulk reassign, add task and CSV export require their own grants. Logs and reassignment may expose sensitive business information. |
| Portal | Inventory → View is required. The employee workflow does not receive manager approval rights. Sales desk includes the client list, schedules, pipeline and communications. Reports need desk view. Payment plan editing also needs inventory editing. Revocation is office-wide. Public guest links remain public. |
| Buildings | All includes future additions. Selected buildings restrict managed inventory views, comparisons, quotes and reservations. Office-wide desk, reports, presentation, stock editing, plan editing and quote revocation cannot be combined with this scope. There is no project-level partition of the CRM database. |
| Website | The dedicated /manage/ editor handles the staff member’s own articles, property titles and body copy, and JPEG, PNG or WebP images. It does not expose the full ACF listing form. Editing published copy requires publish permission. The dashboard for existing roles is unchanged. |
| Security | The last 30 access changes, last recorded sign-in and session counts are available in Manage. Pause withdraws dynamic grants, blocks ordinary single-site password sign-in and ends WordPress sessions. Network session revocation requires a network administrator. Pause preserves records and does not transfer assignments, disable a shared network identity or revoke independent external credentials. WordPress handles passwords, native error screens, recovery and any configured second factor. |

Template names and rules use the non-autoloaded site option pera_core_access_plans_v1. Staff grants and history use protected site-specific user metadata. The bundled palette and logo derive from Pera UI. The signed-in workspace uses the same responsive navigation, heading and card treatment as Manage, with the System / Light / Dark preference held separately in the browser. It prefers the installed Pera UI v1 asset kit (including Manage’s vendored kit if available); Core retains its local palette and a copy of the v1 appearance script as a fallback so it does not require another application. Use the pera_staff_logo_url filter to supply alternative logo artwork. The CRM and Portal integrations remain optional. Cross-installation SSO and conversion away from WordPress are separate migration projects.

## Tests and rollback

Run from the repository root on PHP 8.2. Each CLI fixture runs in its own process.

    for mode in alone reuse_crm dedicated_cap; do
        php wp-content/plugins/pera-core/tests/access.php "$mode" || exit 1
    done
    php wp-content/plugins/pera-core/tests/plans.php
    php wp-content/plugins/pera-core/tests/policy.php
    php wp-content/plugins/pera-core/tests/staff.php reuse_crm
    php wp-content/plugins/pera-core/tests/staff.php dedicated_cap

To roll back, pause dedicated accounts first and deactivate Core. Dynamic grants disappear. Keep the updated CRM membership and Portal access guards while dedicated accounts exist. Data, role, users, history and templates remain stored. Verify legacy sign-in and role access before restoring traffic.
