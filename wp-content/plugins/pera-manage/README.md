# Pera Manage 0.4.0
Private WordPress front-end management hub at `/manage/`.

## Purpose
This is a **read-only navigation layer**. Clicking "Edit", "Add property", "New article", or "Translation tools" opens the **existing WordPress editor/metabox interfaces**. CRM remains at `/crm/`. No ACF/V2/property-save code is introduced.

## Activate
Activate **Pera Manage** in WP Admin > Plugins on staging. Unlike a rewrite-based implementation, this implementation handles the dashboard, performance and website guide paths at template_redirect, so no permalink flush is needed. Also configure your origin/CDN cache to bypass `/manage` and `/manage/`, including query-string variants, independently of PHP headers.

## Access
The dashboard grants the dedicated `pera_access_manage_dashboard` capability to **administrator, manager, and employee** roles. It does not grant `manage_options`, editing, or wp-admin access. Employees/managers get published inventories and existing CRM navigation, not administrative editing links. Subscribers get HTTP 403; logged-out visitors are directed to sign-in. On a normal staff login without an explicit return URL, the default destination is `/manage/`; explicitly requested destinations are preserved.

## What is included
- Overview with counts, quick actions and recently changed properties
- Searchable, paginated property inventory with status/type filters
- Searchable, paginated article/page inventory
- Links to existing translation metaboxes and website tools
- Optional CRM navigation when the CRM access function approves
- Pera UI components and scoped dashboard layout styles
- Cookie-authenticated request, 403 for unauthorized users, private/no-store/noindex response
- Multilingual system-path exclusion for `/manage/`

## Stage validation checklist
1. Activate plugin on staging; visit /manage/ signed out, expect branded WordPress login and safe return.
2. As subscriber expect 403; as visitor expect login; as manager or employee expect dashboard with only published inventory and permitted CRM navigation. Direct /wp-admin/post.php and post-new.php must retain existing restrictions.
3. As administrator, test overview counts, property queries, search, status filters, project/resales taxonomy filters, pagination and content queries.
4. Verify classification against actual `special` term slugs and legacy records; adjust filters if production taxonomy uses different slugs.
5. Click Edit on published/draft properties, and Add Property; confirm the *original* WordPress/ACF editor opens, with unchanged V2 indexing after any subsequent wp-admin save.
6. Visit /de/manage/, /zh/manage/, etc.; verify they do not redirect into a translated internal dashboard, expose data, or become indexed. /manage/ must remain unprefixed.
7. Verify CDN and origin no-store/caching bypass and X-Robots-Tag, including query-string filters and anonymous requests.
8. Check desktop/mobile navigation, table scroll, keyboard focus, native links, OS dark mode and theme modes. Confirm no additional public-site assets load because of the new plugin.
9. Confirm all public pages, /crm/, search/filter AJAX and translations behave unchanged.
10. Check status/access after plugin deactivation: /manage/ should no longer expose dashboard data.

## Non-goals
No custom editor panels, forms, translations regeneration, new REST endpoints, V2 indexing code, schema migration, automated database maintenance or custom CRM interface.

## Staff access validation (v0.2.0)
- Verify `wp role list` and `wp cap list employee`, `wp cap list manager`, `wp cap list administrator` show `pera_access_manage_dashboard` after updating plugin; do **not** grant `manage_options`.
- Test ordinary sign-in for admin, manager and employee redirects to `/manage/` when no `redirect_to` was requested. Deep-link sign-ins to `/crm/tasks/` or a specific allowed page must still return there.
- Already authenticated staff opening login pages should be returned to `/manage/`; subscribers retain the existing client portal behavior.
- Verify employee/manager cannot access draft/private records, Site Performance, Media Library or normal WordPress editing through dashboard shortcuts; original wp-admin access restrictions remain in effect.
- For roles managed by custom role plugins, verify effective capability resolution on production.

## Phase 5 · Pera UI

Deploy the complete pera-manage directory, including vendor/pera-ui/assets. The dashboard uses the installed Pera UI v1 plugin when available. The bundled 1.1.0 runtime supplies the same components when it is inactive. The website guide at `/manage/website-design-system/` still uses the theme. The plugin guide link appears when Pera UI is active. Keep all private paths out of shared caches.

The shared appearance control stores the Manage preference under `pera-manage:appearance`. It follows the device until the user chooses Light or Dark. The dashboard has one navigation menu, displayed as a sidebar at desktop widths and a disclosure on mobile. The analytics renderer remains in the theme. Manage applies component classes to that report and updates the chart palette locally. The role capability version stays at 0.3.0 because this release changes no permissions.

Run `python tools/sync-ui.py --check` in the full repository to check the pinned files against the shared plugin. To refresh them, run the same command without --check, review the diff and adjust the pinned version in the loader call. Preserve fonts/OFL.txt.

Run `python tests/dashboard.py` and `python tests/website-guide.py` from this directory using PHP CLI and Python Playwright Chromium. PHP_BIN and CHROMIUM can point to custom binaries. The fixtures cover routing, restricted links, light and dark modes, mobile navigation, AJAX content tabs, inventory and representative analytics markup. On staging verify real CRM counts, translations, media thumbnails, traffic chart data, country filters, editor links and role access against WordPress.
