# Architectural viewer and Portal accounts

## Staff accounts

Keep the plugin and its front-end sales desk on WordPress. Install the plugin on a separate WordPress site for an independent developer office. The plugin does not implement cross-company tenant separation within one site.

The plugin registers roles on initialisation, including after an update to an already active installation. No live users are created, reassigned or emailed. Use WordPress Users → Add New or edit a user's role. WordPress controls account invitations, login, password recovery and sign-out. Sign in from /portal/ to return to the Portal. The normal password reset and sign-out links are on the account bar.

| Action | Employee | Manager | Portal Administrator |
| --- | --- | --- | --- |
| View plans, compare, create quotes, manage assigned clients, place own holds | Yes | Yes | Yes |
| Team reporting and client assignment | — | Yes | Yes |
| Reservation approval, rejection, releases, deposit records | — | Yes | Yes |
| Revoke quotes | — | Yes | Yes |
| Edit inventory, import CSV, manage pricing, upload media and geometry | — | — | Yes |
| Install plugins or assign site-wide roles | — | — | — |

Use the existing WordPress administrator account for staff provisioning. Portal Administrator includes WordPress upload_files. Manager and Employee do not gain general editing permissions. Don't assign an additional privileged WordPress role to a user who should only have Portal permissions. WordPress combines capabilities.

The default reuse_crm mode keeps CRM staff access to the viewer and sales desk. General Portal access alone no longer permits inventory management or revocation. Review existing custom staff grants before deployment. Use pera_portal_manage_inventory for inventory editing and pera_portal_revoke_quotes for revocation. In dedicated_cap mode CRM access alone no longer qualifies. On an independent installation set PERA_PORTAL_ACCESS_MODE to dedicated_cap in wp-config.php. Access for site administrators, the three new roles and users with the configured Portal capability remains available. No PeraCRM installation is required.

## Importing geometry

In Buildings → Edit → Architectural geometry, choose a JSON file or paste its contents, then save the building. Remove geometry explicitly to restore the illustrative model. An invalid model leaves the previous geometry in place.

Use [site-example.json](assets/src/explorer/site-example.json) as a format example only. Its IDs, footprints and heights are fictional. Replace the IDs with WordPress floor and unit post IDs. These are not floor numbers or marketing codes. A model derived from unscaled selection drawings must include `"source":"schematic"`. The viewer labels it approximate, hides the compass, and rejects façade sunlight samples. Preserve the exact unit outline topology and approved IDs, disclose assumptions about alignment, scale and elevation; do not treat it as a measured survey. Keep the existing 2D SVG plans and their unit code links. Model data is loaded through the staff-only architecture endpoint. Reload the page after updates.

- Coordinates are local metres. Use one origin and rotate the source survey so positive X is east and positive Z is south. Every vertex is [x,z]. Use the actual latitude in degrees.
- Floors have an id, base elevation, floor-to-floor height, outline and units. Each unit needs an id and outline. The viewer extrudes each footprint vertically. Survey dimensions determine shape rather than price or area. Include all storeys for correct context. Unmapped units stay labelled. Missing floors use the clearly labelled demonstration viewer.
- Use simple perimeter polygons, in order, with no holes or repeated closing point. Check polygon intersections, coverage, shared walls and alignment against the architect's plans before client use. The importer checks numeric bounds, duplicate IDs, floor membership and nonzero area. It does not certify the model. The maximum input is 1 MB.
- Optional surroundings use the same base, height and outline fields without IDs. They affect the sunlight estimates and are not displayed as selectable apartments.
- Optional unit facades is an array of zero-based exterior edge indices. Edge 0 goes from point 0 to point 1. The last edge closes the ring. Specify only exterior edges containing windows. Leave empty if unknown.
- Optional photo_id identifies a WordPress image attachment for that specific view. Optional tour is a full HTTPS URL. Optional rooms is a list of objects with label, photo_id, x and y. Position x and y in percentages from the top-left of the unit's plan image. Image plans support hotspots. PDF plans use a room list. Links and images must correspond to the apartment being marketed.
- This format takes measured plan data, not native DWG, Revit, IFC or GLB files. Export or convert design files before import. Use the building's actual floor and unit IDs after any migration.

### Plan-derived generator

Manage stock can generate a schematic model directly from local floor SVGs with matching published unit IDs, configurable illustrative width/height and per-floor translation. It supports polygons, unrounded rectangles and a single closed straight-line path with matrix/translate/scale/rotate transforms. The floor envelope is the convex hull of the unit shapes, not a measured exterior. Unsupported or incomplete floors are listed and omitted rather than invented. The preview is read-only until the operator reviews and commits it; a source/settings/current-geometry digest is checked again at save. The generator always uses `source: schematic` and no facade samples. Regenerate and review after plan changes. See INVENTORY.md for operator steps.

## Sunlight interpretation

The indicator tests the midpoint of each designated façade at half the storey height. The daily estimate counts ten-minute intervals when at least one sample faces the sun without blockage by an imported volume. The clock shows solar time. The three day presets approximate the June solstice, March equinox and December solstice. The default seasonal names assume the northern hemisphere.

This is a direct sunlight estimate, not an interior daylight analysis. It excludes unmodelled obstructions, glass, weather, room depth and window dimensions. Do not present an unverified model as measured sunlight, a guaranteed view or a compliance study.

## Verification

Use php tests/team-and-architecture.php for role and import fixtures. In assets/src/explorer, run sh build.sh to rebuild and node architecture.test.js for sunlight cases. Run python tests/architecture_browser.py with Chromium and Playwright for browser fixtures.

On staging check the existing CRM bridge, a separate user in each role, direct inventory edit permissions, staff login, quote revocation, a real geometry import and media attachment permissions. Verify the 2D fallback and the alignment of the 3D model with the original survey.


