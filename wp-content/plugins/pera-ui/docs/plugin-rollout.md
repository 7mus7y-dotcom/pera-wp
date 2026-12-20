# Plugin UI rollout and portability

## Phase 6

CRM loads Pera UI on its own routes, with the same pinned assets under peracrm/vendor for standalone installs. Its appearance key is `peracrm:appearance`. System follows the OS. Light and Dark override it. The CRM shell owns the switch, navigation, compact forms, workflow tables and application styles. The shared font has a small subset. The additional Montserrat Latin files from @fontsource/montserrat 5.3.1 supply missing characters including dotless ı. The license is in peracrm/assets/fonts.

The public portfolio still receives the slider and its existing citizenship guidance. It no longer loads the private CRM shell stylesheet. Public email preferences, email output, access policies, the theme and both gallery pages are outside this pass. On staging check the public portfolio link as a guest in addition to checking CRM as an advisor.

| CRM stylesheet | CSS rules | Literal colour declarations |
|---|---:|---:|
| crm.css | 1745 | 0 |
| appointments.css | 85 | 0 |
| campaigns.css | 81 | 0 |
| delivery-review.css | 10 | 0 |
| portfolio-card.css | 46 | 0 |
| slider.css | 20 | 0 |
| admin.css | 113 | 0 |

Counts use PostCSS rule nodes and the colour patterns in the original audit. They exclude generated palettes, public pages, rendered HTML and JavaScript. Rules in crm.css are shared across routes.

## Phase 7

The WordPress admin palette is derived from identity.css. Edit the admin components in pera-ui/assets/css/admin.css. Run `python tools/sync-admin.py` from pera-ui to regenerate the small standalone stylesheets. The CRM admin bundle only needs tokens. The remaining bundles also style the plugin's own .pera-admin wrapper. Native editor screens keep WordPress controls. The Currency notification gives existing host variables precedence and can use Pera UI or browser colours without fetching the application bundle. The language router and RTL website stylesheet are unchanged.

## Release checks

From each plugin root with PHP CLI and Python Playwright Chromium installed, run the applicable commands.

- pera-ui — `python tools/sync-admin.py --check` and `python tests/plugin-surfaces.py`
- peracrm — `python tools/sync-ui.py --check` and `python tests/ui-browser.py`
- pera-manage — `python tools/sync-ui.py --check`
- pera-portal — `python tools/sync-ui.py --check`, `python tests/office_browser.py` and `python tests/appearance_browser.py`

The browser fixtures exercise the shell and representative components. On staging, verify real client assignment and advisor visibility, linked titles in logs, long names, active and inactive pipeline stages, appointment edits, campaign previews, translations and keyboard scrolling in Redirects. Use test data. Clear asset caches after deploying complete plugin directories.

## Moving Portal to another WordPress installation

1. From a full checkout, run the Portal checks above. Run `python tools/package.py /tmp/pera-portal.zip` in pera-portal with an unused output path. The installer includes its released assets. No checkout or build tool is needed at the destination.
2. Activate that ZIP on a clean staging WordPress installation with PHP 8.2 or later, a stock theme and all Pera companion plugins absent. Exercise login, permissions, buildings, floor plans, units, reservations, roles, quotes and print. Check the browser network log for requests to the original domain. Verify any ACF-based editing screens and optional services separately.
3. The installer contains code and static assets. For an existing office, back up and separately migrate the required database records, related IDs, users and roles, settings, uploads and private media. Test URL replacements on a copy. Reconfigure domain-specific credentials, mail and callbacks. Reconcile record and media counts and test existing links before switching traffic.
4. Retain the previous install and backup until the new office has passed acceptance. Repeat clean-install tests at release time to catch new dependencies.
