# Pera Core 0.3 — access and portability audit

Reviewed main at 16b0edd5 on 21 December 2026. This is a source review and a diagnostic plugin. Production roles, configuration overrides, network membership, redirects and active plugins require site verification. Core registers a dedicated read-only base role. Application grants and login routing apply only to dedicated staff accounts. Existing accounts are never automatically enrolled.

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

Permissions is an isolated preview. Applications can register their own module and action lists on a shared instance. The tests show a CRM and Portal employee without Website rights. The full catalog is a preview. Only the controls explicitly listed below affect live access.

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

To roll back pause managed accounts first, then deactivate Core. Dynamic grants disappear. Keep the updated CRM membership guard and Portal bridge exclusions while staff accounts exist. The role, users, grant records and templates remain stored.

## Staff access templates

Activate Pera Core alongside Pera Manage. Administrators with manage_options and pera_access_manage_dashboard can open Manage → Users & access at /manage/users/. The link is absent when Core is inactive.

Load Property advisor for CRM and Portal with Website disabled, Sales office consultant for Portal only, Marketing editor for Website only or Start empty. Change the checkboxes and save under a unique name. To duplicate a saved template load it, change the name and choose Save as new template. Updating replaces the selected snapshot. Deletion requires explicit confirmation. Reloading a template discards unsaved changes.

Only selected actions with both parents enabled are saved. Actions are independent. A template with zero actions is rejected. The catalog describes proposed workflows even when the relevant application is inactive. These snapshots never affect real users. See below for the three live controls. All finer template actions and project scopes remain preview-only.

The site option pera_core_access_plans_v1 is created on first save with autoload disabled. There is no network-wide write. Run the storage and validation fixtures with PHP 8.2 from the repository root.

    php wp-content/plugins/pera-core/tests/plans.php

## Managed accounts

Deploy the matching versions of peracrm, pera-portal, pera-manage and pera-core together on the Pera site. On independent installations update each installed integration before onboarding. An older Portal can inherit CRM access, so never install an earlier Portal alongside managed staff. Test on staging with a controlled mailbox first.

1. In Manage → Users & access → Staff accounts choose a starting template and load its choices. Only CRM employee access, Portal employee access and Portal quote creation are copied. Choosing an app authorises its standard employee workflows, including workflows absent from the template. Review these grants and adjust them before confirming. No Website or project-specific grants are provided.
2. On single-site WordPress use a new work email. Creation activates the selected grants immediately with a random password. It does not call the invitation mailer. Never reuse a public account. On multisite provision the dedicated Pera staff role in WordPress first.
3. Expand the account and confirm Send setup link to use the standard WordPress password reset email. A successful request does not confirm delivery. Only a network administrator can reset a shared account from here.
4. Default login prefers CRM then Portal. Requested absolute links under a granted application are preserved. Test assigned versus unassigned clients, Portal inventory and quote creation with a non-admin account before rollout.
5. Update access to adjust the three grants independently of the original template. Pause removes Core grants and ends WordPress sessions except when a multisite site admin lacks network authority. This does not disable the underlying WordPress login, revoke external credentials or transfer records. Never mix the dedicated role with other roles or direct capabilities. Pause before changing roles.

Core stores grants in protected site-specific user metadata. With Core inactive no dynamic capabilities are added. The companion Portal deliberately excludes the dedicated role from its CRM fallback. CRM protects it from public lead conversion and filters advisor eligibility by CRM access. Existing Portal and CRM roles retain their existing behaviour.

Run the isolated onboarding tests from the repository root. WordPress storage, mail and session APIs are simulated.

    php wp-content/plugins/pera-core/tests/staff.php reuse_crm
    php wp-content/plugins/pera-core/tests/staff.php dedicated_cap
