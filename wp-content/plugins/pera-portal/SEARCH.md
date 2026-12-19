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

For staging, verify a building with real SVG IDs in the public and authorised staff views. Check a CSV export and preview, the row edit form and a shared filter link. The search does not change the existing floor-based shortlist lifecycle.
