# Pera UI 1.1

Pera UI is an opt-in WordPress component library derived from the Pera Portal sales office. See the [audit and adoption map](docs/audit.md) for inventory, remaining duplication and migration order.

## Review the gallery

1. Deploy the complete `wp-content/plugins/pera-ui` folder. Activate **Pera UI** in WordPress or run `wp plugin activate pera-ui` in the WordPress root.
2. Open **Manage → Plugin design system** or visit `/manage/design-system/` relative to the site's home URL. No permalink flush or database migration is needed. Exclude this path from any upstream cache that ignores the private response headers.
3. Switch between System, Light and Dark. Select a swatch to copy its CSS variable, use View code for a component, or select an icon to copy its SVG. If clipboard access is unavailable the gallery shows selectable code instead.
4. Filter the example table, preview a dialog and test keyboard navigation. The gallery uses fictional inventory. Its controls never update inventory, clients or appointments.

The gallery uses the same administrator capability as Manage's Site tools (`manage_options`). Its route also works without Manage. Guests go to login and users without the capability receive HTTP 403. Deactivating Pera UI removes the route and the optional Manage link. Portal switches to the matching bundled release. The separate website guide stays available through Manage.

## Website reference

**Manage → Website design system** opens `/manage/website-design-system/`. The route belongs to Pera Manage. It requires Manage access and the administrator capability. It does not require Pera UI. The private document links directly to the active child theme’s main.css, property-card.css and cards-post.css. The preview switch changes media queries only in that document. System restores the original queries. If the browser blocks access to cross-origin CSS, use the device setting. Examples use static content and show the theme as it is, including any remaining inconsistencies. No forms submit and no enquiries are created.

## Portal integration

Portal uses Pera UI 1.1 or a compatible later 1.x release when active. Its office, login, inventory, sales desk, viewer, quotes and presentation use shared tokens via `assets/dist/portal-ui.css`. Office and inventory add shared component classes alongside the existing hooks. Portal retains specialist layouts, maps, chart colours, quote branding and the compact menu. The appearance controller honours the office default and existing `po:mode` preference. The gallery and website previews do not change that preference.

The standalone distribution pins the same assets. Change the library sources or Portal’s adapters, then run `python tools/sync-ui.py` in the Portal directory and commit the regenerated identity.css and appearance.js. Run `python tools/sync-ui.py --check` before packaging. Deploy the Portal folder as a unit so the adapters and generated files match. No schema change or preference migration is needed.

For Portal regression tests run `python tests/office_browser.py` and `python tests/appearance_browser.py` in the Portal directory, then repeat with `PERA_UI_TEST=shared`. Run `python tests/website-guide.py` in pera-manage for the website gallery. On staging verify the actual plugin load order, saved branding, access rules, CDN stylesheet access and cache exclusions for both private routes.

## Adopt a screen

Call `pera_ui_enqueue()` on the screen's enqueue hook before styles print. The library registers versioned style and script handles named `pera-ui-v1`. Use the style handle as a dependency for page-specific CSS. The gallery stylesheet and behavior are private to the gallery.

```php
if ( function_exists( 'pera_ui_enqueue' ) ) {
    pera_ui_enqueue();
}
```

```html
<section data-pera-ui data-pera-preference class="example">
  <div class="pera-card pera-stack">
    <h2 class="pera-heading">Apartment A-204</h2>
    <div class="pera-row">
      <span class="pera-badge" data-tone="success">Available</span>
      <button class="pera-btn pera-btn--primary" type="button">Open details</button>
    </div>
  </div>
</section>
```

Place component classes inside the root. Use the narrowest wrapper for widgets. Scope page-specific rules to the plugin's own container. Keep markup, authorization, actions, error handling and translated labels in the consumer. Use logical spacing for RTL. Use a focusable, labelled `.pera-scroll` around wide tables. Use real buttons and a native dialog opened with `showModal()` for keyboard and focus support.

## Appearance and brand

Default roots follow the device. Set `data-appearance="light"` or `"dark"` to pin a fragment to its host. Add `data-pera-preference` on roots that should share the browser setting and put buttons with `data-pera-mode="system"`, `"light"` or `"dark"` inside. The library sets aria-pressed and stores `pera-ui:appearance`. Storage failures fall back to in-memory operation. Portal's existing `po:mode` remains independent. Print uses light surfaces. Target browsers must support CSS light-dark() and color-mix().

Edit the palette in [identity.css](assets/css/identity.css). Use **action/action-text** for buttons, **link** for readable brand text, **ink/muted** for body text, **shell/soft/tint** for panels, and **positive/warn/negative** for state. Use the `--pera-ui-` prefix. For a custom brand override accent, on and strong together on the wrapper and recheck contrast. Never use a brand swatch alone to indicate a status.

## Independent distribution

For a plugin that must run without Pera UI, bundle a pinned copy of the entire assets directory, including the font licence. Load its loader after plugins have loaded and before printing styles.

```php
require_once __DIR__ . '/vendor/pera-ui/assets/loader.php';
pera_ui_v1_load( plugin_dir_url( __FILE__ ) . 'vendor/pera-ui/assets/', '1.1.0' );
```

The loader prefers the installed v1 library. Otherwise the first registered v1 bundle supplies the shared handles. Each release must retain the v1 class contract, or introduce a new major handle for breaking changes. Refresh bundled assets from the release together. Keep a consumer's required minimum version in sync. Icon markup uses the same-origin sprite at `assets/icons/symbols.svg#po-i-NAME`. Replace any copied gallery host URL with the consumer's asset URL for portable templates. The 34 symbols and Pera mark originate in Portal. Montserrat is bundled under [SIL OFL](assets/fonts/OFL.txt).

## Verification

Run `python tests/gallery.py` from the plugin directory with PHP CLI and Python Playwright Chromium. Set PHP_BIN and CHROMIUM to custom executables if needed. Tests use CLI WordPress stubs and a local browser fixture. Also test login redirects, capability gates, cache headers, theme and asset optimization on staging. Check for a single loaded copy of the kit and no gallery assets on ordinary pages.
