# Building search

Open a building, enter a unit code, layout or view, or combine the dropdowns and ranges. Results refresh without reloading the document. The link includes the filters. The floor selector still controls the detailed plan. In 3D, gold segments show building matches. Select one to open the corresponding floor. The demonstration geometry is schematic.

## Inventory

In Portal Units Manager, expand **Search details** under Type. The following optional CSV columns are also available. Omitting a column on update keeps its previous data. A blank cell clears the stored override.

| Column | Example | Behaviour |
| --- | --- | --- |
| bedrooms | 3.5 | When blank, infer from a layout such as 3+1, 3.5+1 or Studio. |
| orientation | South | Use a vertical bar between multiple exact labels. |
| view | Sea | Use consistent spelling and case across the building. |
| balcony | yes | Use yes, no or blank for unknown. |
| terrace | no | Use yes, no or blank for unknown. |

Unknown values do not satisfy a filter on that field. Use numeric floor numbers for ranges. Price per m² uses gross area, falling back to net when gross is missing. No currency conversion is performed. Select one currency for a consistent budget. Price sorting groups currencies.

## Tests

Run `php tests/unit-search.php` for the fixture-backed search and import checks. Run `python assets/src/explorer/smoke.py` with Playwright and Chromium installed for the browser checks. The suite deliberately simulates an HTTP 503 and a browser without WebGL.

For staging, verify a building with real SVG IDs in the public and authorised staff views. Check a CSV export and preview, the row edit form and a shared filter link.

## Comparing apartments

Add a unit from a search result, the unit details or the 3D viewer. Shift-clicking a 2D shape also toggles it. Changing buildings or floors keeps the same shortlist. Compare shows one column per apartment, with the building, floor, price, price per square metre, payment options, area, features and plan. Select a unit code to return to its floor. The overview groups totals and average rates by currency. Units without prices are excluded from price totals.

The browser stores unit IDs in session storage scoped to the WordPress site, user and viewer mode. Use Clear next to the comparison count between clients. The filter reset only resets search criteria. Shared links include compare_ids and require Portal access. They retrieve current records, not frozen offers. Old units links resolve once on the initial floor. Refreshing removes missing or inaccessible entries and preserves the IDs if the request fails.

Optional payment_options in Units Manager and CSV holds descriptive terms, with a vertical bar between options. There is no instalment calculation. The authenticated comparison request reads these terms.

## Moving the plugin

The plugin supplies its templates, scripts, styles and data routes. The active WordPress theme supplies the standard header and footer and may override styles. CSS variables have Portal defaults. There is no import of the Pera child theme. On a separate installation verify published building and floor relations, SVG and plan media, ACF configuration, role capabilities and permalink rules. The default access check can use Pera CRM with an administrator fallback. Configure dedicated capabilities for other staff without CRM.
