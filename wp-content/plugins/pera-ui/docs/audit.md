# Pera interface audit

Baseline [4f0a9d3](https://github.com/7mus7y-dotcom/pera-wp/tree/4f0a9d30e7fc06e28bba03f7c6445a34bee2a1f9/wp-content). Portal after PR #1795 is the visual reference. This review covers the seven first-party plugin entry points, three must-use plugins and the theme's main stylesheet. It excludes third-party plugins, dependencies, generated email HTML and the rest of the public theme.

## Where the designs diverge

| Area | CSS files | Bytes | Custom properties | Colour declarations | !important | OS scheme queries |
|---|---:|---:|---:|---:|---:|---:|
| Portal | 6 | 94,192 | 79 | 0 | 85 | 0 |
| PeraCRM | 9 | 332,370 | 131 | 844 | 69 | 19 |
| Manage | 1 | 11,302 | 0 | 10 | 0 | 2 |
| Currency | 1 | 1,238 | 0 | 5 | 0 | 0 |
| Multilingual | 1 | 5,226 | 0 | 0 | 0 | 0 |
| 301 Redirects | 1 | 1,219 | 0 | 0 | 0 | 0 |
| WebP Tools | 0 | 0 | 0 | 0 | 0 | 0 |
| Child theme main.css | 1 | 139,061 | 100 | 311 | 45 | 13 |

PostCSS counted unique declared custom property names per area and non-variable declarations containing hex, RGB(A), HSL(A), white or black, including fallbacks. Counts measure maintenance exposure. They do not establish 844 defects or how much CSS loads on one page. OS queries count media blocks containing prefers-color-scheme. Portal instead uses color-scheme and light-dark(). Its overrides include print and SVG rules that need individual review. Inline PHP and JS styles are outside these counts.

The inventory comprises Portal's six dist stylesheets, CRM's admin.css and frontend appointments, campaigns, crm, delivery-review, email-preferences, fonts, portfolio-card and slider CSS, plus Manage's manage.css, Currency's currency.css, Multilingual's rtl.css, Redirects' admin.css and the child theme's css/main.css. The empty Portal source scaffold is excluded.

## Findings and decisions

1. **Portal** owns a local font set, office navigation, light/dark palette, cards, fields, status colours and a 34-icon sprite. The new kit takes these as the visual reference. Preserve white-labelled office settings, previously issued quotes, floor-plan colours, 3D controls and print behavior in Portal. Check inherited variables inside embeds before removing any compatibility code.
2. **Manage** enqueues the child theme's main.css and inherits its header, drawer, cards and buttons. Its KPI colours receive separate dark-mode fixes, and tables have a 730px minimum width. Start with KPI cards and table containers. Preserve the dashboard's permission checks, sorting, pagination, recent-content fragments and analytics. Migrate the header last.
3. **CRM** has the highest migration cost. Its 277,961-byte crm.css recreates theme primitives under .crm-page and extensively restyles client profiles, queues, logs and pipelines. fonts.css imports Google-hosted Montserrat. Replace the import after confirming local glyph coverage. Move by route, starting with logs and lists, then overview, client records, pipeline, calendar and campaign tools. Retain advisor visibility, data operations, email HTML and print rules. Review the separate admin.css in its own pass.
4. **Currency** uses theme variables with hardcoded fallbacks in its toast. Map the surface, border and text first. Keep safe-area positioning, reduced motion, money formatting and left-to-right number isolation. Avoid loading a full application shell for a toast.
5. **Multilingual** adapts header, menus and text to RTL while preserving LTR layout geometry. Keep language behavior in the plugin. Check its country and translation admin controls for inline styling during their migration. Test mixed Arabic or Persian text, Latin addresses and prices.
6. **301 Redirects** uses a 900px scrollable admin table and preserves table structure at the WordPress 782px breakpoint. Reuse the overflow pattern with keyboard access. Keep long URL inspection and native admin actions available.
7. **WebP Tools** adds an inline red broken-image marker. Use a labelled danger state when adopting shared notices. Keep media processing and WordPress controls unchanged.
8. **Must-use plugins** register land listings, ACF fields and an isolated property layout preview gate. No independent component stylesheet was identified. Leave core editors and access controls intact.
9. **Public theme** uses its own tokens and breakpoints. Preserve public page layouts and search behavior. Map common colours first, then test representative home, property and article pages before any public rollout.

## Component migration map

| Existing patterns | Shared destination | Preserve locally |
|---|---|---|
| Portal --po-* and CRM --surface, --brand, --text | Scoped --pera-ui-* palette | Brand overrides, document and data colours |
| Portal .po-rail, Manage .offcanvas-nav and CRM shell | .pera-rail, .pera-nav, aria-current | Menu items, role filtering, collapse and mobile behavior |
| .po-card, .card-shell, .pm-stat, .po-stat | .pera-card, .pera-stat | Metrics and links |
| .po-grid, .po-row, .crm-page .grid-3 | .pera-grid, .pera-row, .pera-stack | Pipeline columns, maps and complex grids |
| #po-panel button, .btn--solid, .btn--ghost | .pera-btn with primary, secondary, ghost or danger modifier | Click handlers and disabled states |
| Portal labels, .crm-form-stack, .pm-filters | .pera-field, .pera-input, .pera-check | Validation, field names, saved filters |
| .ps-table, .crm-table, .pm-table, .pera-redirects-table | .pera-scroll, .pera-table | Sorting, sticky cells, responsive row details, pagination |
| .po-tag, .crm-derived-badge, .pd-notice | .pera-badge, .pera-notice with data-tone | State mapping and translated text |
| .po-editor, .pd-dialog | dialog.pera-dialog | Workflows, focus return and validation |
| .po-icon and plugin-specific SVGs | .pera-icon with the shared sprite | Unique maps, plans and illustration assets |

## Adoption order and checks

Phases 1–3 establish this audit, the standalone library and the private gallery. Manage has separate administrator links to the plugin gallery and the website guide. Its dashboard and the public theme retain their existing styling.

- **4 · Portal** Integrated the office, desk, viewer and public offers with shared Pera UI tokens and a pinned standalone fallback. See the [integration notes](../README.md#portal-integration). Check saved branding and embedded pages against the live theme on staging.
- **5 · Manage** Test the lower-risk cards and tables before removing any dependency on main.css. Check administrator, manager and employee menus.
- **6 · CRM** Track selector and literal counts per route. Remove superseded rules alongside converted templates. Verify long names, linked page titles, dense tables and empty states.
- **7–9 · Remaining plugins, theme and automation** Adopt only the surfaces each plugin needs. Add automated checks for colour literals outside the palette, unscoped rules and duplicate font loading.

For each release compare system, light and dark modes at phone, tablet and desktop sizes. Inspect keyboard focus, 200% zoom, RTL, disabled states and print where relevant. Check the plugin both alone and with the shared library. Roll back a consumer by restoring the matching template and CSS together. Do not delete its fallback while it supports standalone installations.
