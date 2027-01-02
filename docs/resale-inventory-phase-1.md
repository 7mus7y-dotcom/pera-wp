# Private resale inventory · Phase 1

[Card 232](https://trello.com/c/A5cwMIr0) supersedes the child-post design. Main at `fe7dddd1` already included #1758 and #1759. This change keeps their local field keys, saved metadata, readonly UUID, media references and preview query parameters. The old preview had since been wired into the public template, where empty unit fields could inherit master data. The dedicated document now renders independently.

## Controls and ownership

1. On an isolated test site with the child theme and ACF Pro, set `define( 'PERA_RESALE_INVENTORY_ENABLED', true );` in test configuration. Otherwise the field group stays unregistered.
2. On a synthetic Property, enable **Enable private resale inventory for this development**. The default is off. The switch precedes the conditional repeater so ACF saves it first. Save the Property and reload before previewing.
3. Use **Preview saved resale** next to a saved UUID. Links require a WordPress nonce bound to the Property and UUID, administrator capability (`manage_options`) and permission to edit that Property. Expired links require reopening the editor. Missing, ambiguous and disabled rows fail closed. No new rewrite or public unit URL exists.
4. Turn the development switch off to hide and retain rows, or remove the constant to disable all developments. Disabled repeater updates short-circuit before ACF can clear hidden inputs. Neither switch deletes attachments. For a code rollback revert the PR commit without changing metadata. The previous code lacks these switches and has an older preview handler, so prefer disabling in place.

The master owns the development name, location, map, facilities and shared narrative. The preview displays its name and facilities. Each row owns title, proposed slug, availability, bedroom/bathroom counts, gross/net areas, floor and total floors, USD price, TRY maintenance, furnishing, occupancy, view, balcony, citizenship eligibility, highlights, description, investment analysis, FAQ, main photo, gallery, plan, MP4, SEO title and meta description. Empty unit fields stay empty. SEO values are review text only. The page sends private/no-store and noindex headers and omits theme header/footer, forms and shortcodes. Existing WordPress media URLs retain their existing access policy.

The durable reference is (Property ID, UUID v4). The early ACF filter runs before the repeater reduces rows to a count. Signed editor identity follows a sorted row and overrides changes to the readonly value. Only previously saved IDs on that Property may be retained. New, invalid, foreign or repeated IDs receive fresh UUIDs. ACF's duplicate event clears the copy's identity and preview link before sorting. For programmatic full-row updates without editor markers the first occurrence owns a repeated ID. Direct database writes and partial subfield writes bypass this contract. No backfill runs.

## Dependency audit

- Child theme `inc/modules/v2-loader.php` loads `inc/v2-units-index.php` and `inc/ajax-property-archive.php`. The existing priority-20 ACF save hook still indexes `v2_units`. Normal Property saves can still trigger existing indexing and cache invalidation. No resale code calls those writers or feeds search, filters, cards or maps.
- `inc/admin/property-latest-offers.php` reads `_pera_latest_offers`. `parts/home-special-offers.php` queries `so_image`. Both remain separate. The public `single-property.php` is unchanged and the new handler sets no public template globals.
- Pera Connect's property API pricing and recovery code uses V2 metadata. No new API schema, REST field group, translation mapping, CRM identifier, portfolio token or Portal workflow was added.

## Verification

- PHP WASM 8.5.14 lint passed for the two modules, template and integration test. Existing `property-card-resale-pricing-test.php` and `single-property-resale-price-link-test.php` passed.
- Disposable WordPress 6.8.3 with SQLite and ACF core 6.8.13.1 passed `tests/resale-inventory-integration.php` under the child theme. In a fresh CLI installation with admin ID 1, load WordPress and ACF core without Pro or the child theme active, define `PERA_SYNTHETIC_TEST` as boolean true and require that test file. It writes synthetic fixtures and should only run in a disposable database. It substitutes Pro's repeater storage via type filters. WordPress metadata, ACF dispatch and field rendering, nonces, capabilities and attachment resolution run directly.
- Three synthetic Imperium apartments all had two bedrooms, different attachment IDs and USD 345,000 / 415,000 / 530,000 prices. The sold middle unit changed to USD 420,000. Reverse order, changed readonly input, duplication, selected media and content, switch retention, wrong nonce, anonymous and editor denial passed.
- Playwright Chromium reviewed the WordPress-rendered HTML at 1440×950 and 390×844 with a local placeholder for the selected attachment. No horizontal overflow or forms. Sold label, price and eligibility remained readable. A simulated ACF duplicate callback cleared the clone moved before its source.

ACF Pro was unavailable. Before enabling any real development, repeat the fixture in its actual editor, save and reload after each edit, drag, duplicate above source and switch change. Check gallery, plan and MP4 persistence, confirm no attachment removal, compare public V2 and offer results, and verify 404s, headers and CDN bypass over HTTP with admin, editor and anonymous sessions. The browser check used rendered HTML and did not exercise an authenticated HTTP request or a deployed cache.

## Later work

Validate publication readiness and slug/H1 uniqueness before unit routing. Then design unit-level indexing, filtering, sorting, pagination and maps. Introduce composite references for enquiries, CRM, favourites and portfolios before SEO, translation and sitemap integration. Require a separately approved pilot migration and activation. Assess Special Offers retirement only after parity and dependency review.
