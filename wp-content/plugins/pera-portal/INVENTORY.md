# Manage stock

Open **Portal → Manage stock** as a Portal Administrator or WordPress site administrator. The route is `/portal/?office=manage`. This is part of the plugin. It uses the existing building, floor and apartment records. The new development grouping does not provide tenant or company isolation.

## Sales Office navigation

Open **Sales office → Developments** (the existing `?office=buildings` link still works). Each published development has a card with its own published buildings. Choose a block and open the viewer. Inventory and Payment plans use the same development/building hierarchy. Unassigned buildings remain available until assigned in Manage stock. The viewer groups its building switcher by development and preserves cross-building comparisons. The last selection is remembered in the browser per Portal site and advisor; it is not an access grant.

Development membership is organisational, not a separate access boundary. Existing Portal permissions and published-inventory visibility are unchanged. No migration is required.

## First setup

1. Create a development. Use **Assign building** to group a previously unassigned building or create a building. Existing records stay in place.
2. Create a floor with a numeric level. Zero and negative levels are supported.
3. Create an apartment or download the CSV template, fill it in and import the file. Review all changes before applying. A successful save publishes records immediately. Select an empty floor and choose **Delete floor** to move it to WordPress Trash after confirmation. All apartment records (including drafts and trashed units) block deletion; no apartments or media are deleted. An administrator can restore the floor before normal WordPress Trash retention expires.
4. Upload a floor SVG whose element IDs match the apartment codes exactly. Use a viewBox, simple paths, polygons and text with direct fill and stroke attributes. The importer rebuilds the drawing with a restricted set of elements. It drops stylesheets, external references, images and scripts. Check **View drawing** and test selection in the viewer. An office drawing takes precedence over an existing floor attachment. The old attachment is retained. Replace the drawing after adding units.
5. Add individual JPG, PNG or PDF apartment plans. For measured 3D data, choose **3D geometry** and upload the building JSON described in ARCHITECTURE.md. CSV exports include the WordPress floor and apartment IDs. A new geometry file replaces the active building model. Keep the source files separately.
6. On the Inventory page, check the viewer, comparison and a new quote before sharing a development. Already issued quotes keep their saved snapshot.

## Spreadsheet rules

Each import targets the selected floor. Use up to 500 data rows and 4 MB per file. CSV accepts UTF-8 comma or semicolon separators. XLSX reads the first standard sheet part (sheet1.xml), columns A–Z, with literal values only. Export is UTF-8 CSV. Format codes as text in Excel to keep leading zeros. PHP DOM is required for drawings and XLSX, and PHP ZIP for XLSX.

| unit_code | unit_type | currency | price | status | net_size | gross_size | bedrooms | balcony |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| A101 | 2+1 | USD | 500000 | available | 87 | 112 | 2 | yes |

- Match by apartment code on the selected floor. Use unique codes. Leave unit_id, floor_id and version empty for new rows. Preserve these columns for existing rows to detect outdated exports. Omitted columns preserve stored values. Blank cells clear optional fields. Omitted apartments stay in the database.
- New rows require unit_code, currency (USD, TRY, EUR or GBP) and status (available, reserved or sold). Manual reserved status has no expiry and creates no client reservation. For a time-limited hold use the sales viewer.
- Use positive prices or leave unpriced. Use up to two decimals without thousands separators. Optional columns include sort_order, orientation, view, terrace and payment_options. Balcony and terrace take yes, no or blank.
- Search and select visible apartments before entering a signed percentage or changing availability. Filtering clears the selection. Percentages apply independently in each currency with rounding to the nearest minor unit. A stale version, active reservation or failed audit write prevents the batch from saving. Use InnoDB for posts, postmeta and reservation tables.
- **History** shows recorded workspace edits and apartment plans. **Project history** shows the selected development, building and floor events. This log starts with this release. Direct database changes and legacy WordPress admin edits are outside it. The reservation workflow retains its own event history.

## Staging checks

Run the CLI tests in tests/ and the Chromium tests with Playwright. The fixtures use mock WordPress calls and SQLite. On a staging copy, verify the role matrix, create a test development, round-trip an export, inspect the SVG, test plan uploads, and issue a quote. With two separate users, place a hold after a price preview and confirm the batch is rejected. Also test simultaneous submissions on MariaDB, check history and verify existing quote snapshots and ACF fields. Exclude authenticated Portal pages from page caching.

