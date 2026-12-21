# Pera Core 0.2 — access and portability audit

Reviewed main at 16b0edd5 on 21 December 2026. This is a source review and a diagnostic plugin. Production roles, configuration overrides, network membership, redirects and active plugins require site verification. No activation migration, grants, login hooks, public routes or changes to user records are added by Core.

## Run the inventory

On a staging copy with the normal plugins loaded, activate pera-core and run these commands from the WordPress root. Use --url on multisite to select each relevant site. Restrict the output to administrators.

    wp pera-core audit
    wp pera-core audit 123

The first scans site users in batches and lists staff candidates. The second checks a single numeric site user ID, including clients or leads. No names, contact details or tokens are printed. Dashboard capability alone says nothing about permission to edit posts or listings. Special-purpose Portal roles can have separate screens without general entry. An unavailable helper means that integration could not be evaluated. Direct/admin includes capability grants supplied by other plugins. Quote preview follows the current PHP logic without impersonation. User-specific filters or multisite context can change results, so confirm with staging accounts. This is a site-level snapshot, not proof of record access.

## Findings and migration order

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

## Proposed decision model

Permissions is an isolated preview. Applications can register their own module and action lists on a shared instance. The tests show a CRM and Portal employee without Website rights. There is no active registry wiring, live policy, role replacement or enforcement yet.

1. Register only installed applications. Template booleans supply defaults, individual booleans replace the same keys. Application, module and action must each resolve to true. Missing keys deny. A child cannot override a disabled parent.
2. Keep record ownership, team and project membership, suspension and commercial limits as additional mandatory checks. Never use preview alone to authorise a request.
3. Compare intended grants with existing behaviour in staging. Include direct URLs, REST, AJAX, exports, uploads and administrative actions. Test two projects and users with different assignments. Protect the last administrator and keep a recovery path.
4. Ship read-only comparison in Manage before enabling writes. Migrate per application with a saved baseline, explicit exceptions and rollback. Existing plugins must still boot alone. Once a site opts into restricted policies, losing Core must fail closed for protected actions.
5. Repeat clean WordPress tests with CRM only, Portal only, both and neither, with a stock theme and Core on and off. Existing Portal CI covers a standalone install and relocation. Independent installations need separate identity provisioning or SSO. Removing WordPress also requires replacing user, storage, routing and job services.

## Tests

Run from repository root with PHP 8.2. Each mode uses a separate process. Integration fixtures load the repository's actual CRM and Portal access helpers with simulated WordPress users.

    for mode in alone reuse_crm dedicated_cap; do
        php wp-content/plugins/pera-core/tests/access.php "$mode" || exit 1
    done

To roll back deactivate pera-core. Existing saved previews remain dormant.

## Staff access templates

Activate Pera Core alongside Pera Manage. Administrators with manage_options and pera_access_manage_dashboard can open Manage → Users & access at /manage/users/. The link is absent when Core is inactive.

Load Property advisor for CRM and Portal with Website disabled, Sales office consultant for Portal only, Marketing editor for Website only or Start empty. Change the checkboxes and save under a unique name. To duplicate a saved template load it, change the name and choose Save as new template. Updating replaces the selected snapshot. Deletion requires explicit confirmation. Reloading a template discards unsaved changes.

Only selected actions with both parents enabled are saved. Actions are independent. A template with zero actions is rejected. The catalog describes proposed workflows even when the relevant application is inactive. These snapshots never affect real users. Project scoping, account assignment, invitations and runtime enforcement remain pending.

The site option pera_core_access_plans_v1 is created on first save with autoload disabled. There is no network-wide write. Run the storage and validation fixtures with PHP 8.2 from the repository root.

    php wp-content/plugins/pera-core/tests/plans.php
