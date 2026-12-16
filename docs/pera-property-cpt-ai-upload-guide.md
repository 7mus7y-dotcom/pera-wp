# Pera Property CPT AI Upload Guide

Last reviewed against `main`: 3 December 2026.

Media workflow updated 16 December 2026.

Current code authorities:

- `wp-content/themes/hello-elementor-child/inc/acf-fields.php`
- `wp-content/themes/hello-elementor-child/inc/v2-units-index.php`
- `wp-content/themes/hello-elementor-child/inc/seo-property.php`
- `wp-content/themes/hello-elementor-child/single-property.php`
- `wp-content/themes/hello-elementor-child/inc/admin/property-latest-offers.php`
- `wp-content/plugins/pera-multilingual/`

## Purpose

This guide instructs an AI assistant how to prepare and populate Pera Property WordPress `property` CPT listings for:

- New-build projects
- Individual resale properties

Authoritative examples:

- Project listing: post `55912`
- Resale listing: post `59052`

The AI must inspect supplied source material, prepare accurate content, populate the CPT through guarded WP-CLI commands, verify the result, and leave publication to a human.

## Non-negotiable workflow rules

1. If the user supplies a post ID, update only that post.
2. If no ID is supplied, create a new `property` post with status `draft`.
3. Never modify a published post without explicit confirmation naming the post ID.
4. Never publish a new listing automatically. Keep new posts as drafts; preserve the status of an explicitly approved existing-post update.
5. Before any write, verify `get_post_type($id) === "property"`.
6. Prefer small, idempotent batches during initial testing. A full importer may be used after the field mapping is confirmed.
7. Use exact ACF field keys for checkbox, true/false, repeater, gallery and other structured fields.
8. Verify stored values after every substantive write.
9. Never invent missing facts, prices, facilities, eligibility, yields, distances, completion dates or developer claims.
10. Record contradictions and missing information rather than silently resolving them.
11. Make every preflight check before the first mutation. A command that fails after partial writes is not a safe importer.
12. Preserve the existing post status when updating an approved published listing. Do not demote or republish it as a side effect.
13. For a fresh upload, use a stable internal import key and check both that key and relevant existing project-name records before creating the draft. Do not reinterpret “fresh upload” as permission to refresh an unrelated draft.
14. Resolve required taxonomy terms before creating or updating a post. Validate the live term’s taxonomy, slug and exact intended meaning; do not validate against a guessed plural label.
15. If any write or post-write validation fails while creating a new draft, remove the incomplete draft and report that nothing usable was created.
16. Prices belong only in the official V2 or Latest Offers pricing structures. Do not place prices in the title, excerpt, narrative fields, highlights, district analysis, FAQs or SEO copy.

## Published-post backup and rollback

Before changing an approved published post:

1. Export the exact post fields, taxonomies and meta keys that the command may change.
2. Store a timestamped snapshot outside the post or in a uniquely named backup meta key.
3. Validate that structured values such as repeaters and maps can be decoded before writing anything.
4. Print the snapshot location or backup key in the command output.
5. Keep the snapshot until the edited listing has been reviewed.

A rollback command must restore the snapshot as captured. Do not make restoration conditional on the post still matching an assumed intermediate state. Never claim a backup is complete if it omits a field that the update command can change.

## Project-name confidentiality rule

By default, the actual commercial project or development name may appear only in the internal ACF field:

- `project_name`

It must not appear in:

- WordPress post title
- Slug
- Excerpt
- Post content
- Project summary
- Main description
- Editorial sections
- FAQs
- SEO title or description
- Image titles, filenames or alt text prepared by the AI

Use neutral alternatives such as `the project`, `the development`, `this property` or `the residence`.

Do not add developer or construction-credibility material to public narrative fields. Leave the dedicated developer profile blank.

Apply the same discretion to named resale compounds or residences unless the user explicitly authorises public use. A user may, for example, approve a recognised compound name for a resale title and SEO because buyers search for that name.

When an exception is approved:

- Record the exact permitted name or spelling and the public fields in which it may appear.
- Use it only where it materially improves identification or search relevance.
- Keep unrelated internal names, developer codes and inventory labels private.
- Run an audit for both the permitted spelling and confidential variants before handoff.

This is a content workflow rule, not a technical secrecy boundary. The theme may expose `project_name` to authorised frontend-admin users, and the multilingual plugin treats it as translatable metadata.

## Source handling

Typical source material includes brochures, presentations, price lists, availability sheets, floor plans, maps, videos and image folders.

Classify each extracted fact as:

- Confirmed by supplied source
- Confirmed by the user
- Derived mechanically, such as a minimum across a price table
- Missing or contradictory

Marketing copy in a developer brochure is not independent evidence. Ignore developer statistics and construction-credibility claims rather than reproducing them.

Do not make absolute safety claims. Prefer `advanced seismic protection`, `seismically engineered` or a precise description of the installed system. Never describe any building as earthquake-proof.

Use this source priority when facts conflict:

1. Current user-confirmed facts
2. Current availability or price list
3. Current official project material
4. Older brochures and presentations
5. Public third-party sources

Do not silently convert a relative statement such as “eight months to delivery” into a definitive completion date. Calculate and label a provisional calendar month from the conversation date, disclose the assumption to the user, and store it only after approval or when the user has expressly instructed the upload to proceed on that basis. If an official source gives a conflicting month, flag the conflict rather than choosing whichever is more convenient.

## Writing standards

### Titles

The public post title should be imaginative, benefit-led and location-aware. It must not reveal the project name unless the user has approved a specific public-name exception.

Example style:

`Contemporary Green Living with Advanced Seismic Protection in Topkapi`

The SEO title should be direct and search-focused.

Example style:

`New Build Apartments for Sale in Topkapi, Istanbul`

### Excerpt

Write one concise sentence summarising property type, location and the strongest verified benefits. Do not repeat the forbidden project name.

### HTML conventions

Rich-text fields should use simple semantic HTML:

- Paragraphs: `<p>...</p>`
- Lists: `<ul><li>...</li></ul>`

Avoid decorative classes unless an existing template specifically requires them.

Plain-text conventions:

- `property_highlights_text`: one concise highlight per line, no bullets. Keep the list short and do not repeat features already shown in the Facilities section.
- `property_faq_text`: `Question?|Answer.` with a blank line between entries. Include no more than five FAQs.
- `estimated_rental_yield`: short value only, and only when defensible
- Prices and price ranges: never repeat them in public prose or SEO. Keep them in V2 or the approved Latest Offers fields so future discounts require one pricing update rather than editorial rewrites.

Do not copy typographical or spacing errors from legacy examples.

### Mandatory content limits

- Quick facts: no more than five list items. Each item must be a short sentence of no more than 100 characters.
- Property highlights: keep the list concise and limited to the most important differentiators. Exclude facilities already selected in the `facilities` checkbox field.
- Location and district analysis: no more than two paragraphs, with no more than four sentences in each paragraph.
- Investment and rental potential: no more than two paragraphs, with no more than four sentences in each paragraph.
- Developer and construction credibility: always ignore this section and leave `property_developer_profile` blank.
- FAQs: no more than five question-and-answer pairs.

## Core narrative fields

Populate fields only when applicable and adequately sourced:

| Field | Purpose |
|---|---|
| `project_summary_heading` | Normally `Quick facts` |
| `project_summary` | Maximum five short HTML bullets; each no more than 100 characters |
| `whats_special_heading` | Benefit-led section heading |
| `about_this_project` | Main property description in HTML |
| `location_info_heading` | Location/distances heading |
| `distances` | Verified HTML list of distances or travel times |
| `property_editorial_intro` | Short editorial introduction in HTML |
| `property_highlights_text` | Short list of key differentiators not duplicated in Facilities |
| `property_district_analysis` | Maximum two paragraphs and four sentences per paragraph |
| `property_investment_potential` | Maximum two paragraphs and four sentences per paragraph |
| `estimated_rental_yield` | Only when supported; otherwise leave blank |
| `property_buyer_suitability` | HTML list of suitable buyer profiles |
| `property_developer_profile` | Always leave blank; developer/construction credibility is ignored |
| `property_faq_text` | Maximum five plain-text question/answer pairs |
| `seo_title` | Direct search-focused title |
| `seo_meta_description` | Concise search description |

Always leave `property_developer_profile` blank for both projects and resales.

## V2 units and pricing: mandatory system

Always use `v2_units`. Do not populate legacy pricing fields for new work.

Legacy fields include:

- `price`
- `price_usd`
- `bedrooms_2`
- `size`

Historical posts still contain these values, but current archive filtering, sorting, cards, the single-property template and property SEO use V2 data.

Some legacy code retains fallbacks for old listings. That is not a reason to write legacy fields on new listings.

### V2 ACF keys

| Field | ACF key |
|---|---|
| `v2_units` | `field_695ce53e6547f` |
| `v2_bedrooms` | `field_695ce56365480` |
| `v2_gross_size_min` | `field_695ce59565482` |
| `v2_gross_size_max` | `field_695f9830776c4` |
| `v2_price_usd_min` | `field_695ce5aa65483` |
| `v2_price_usd_max` | `field_695f983c776c5` |
| `v2_index_key` | `field_695ce6b9c6448` |

### New-build projects

Create one row per bedroom type. Each row may contain:

- Bedroom count
- Minimum gross size
- Maximum gross size
- Minimum USD price
- Maximum USD price

Use the current availability/price list, not brochure launch prices. Round sensibly when the user permits it, but do not distort the range.

If the user instructs pricing to be derived from a rate per square metre:

- Use the explicitly approved area basis, normally the sale/gross area rather than net area.
- Record the confirmed rate and calculation basis in the command output.
- Calculate each bedroom row from the minimum and maximum verified gross areas for that type.
- Do not mix net, net-plus-balcony and sale/gross measurements.
- Treat the result as derived pricing, not a developer price list.
- Keep the derived prices out of narrative and SEO fields.
- Preserve exact calculations unless the user has authorised sensible rounding.
- Flag unusual outlier plans before allowing them to widen the public range.

If room types contain half-room labels such as `3.5+1`, do not invent a decimal bedroom value. Merge or round them into an integer bedroom row only after the user confirms the grouping rule.

### Resale properties

Create exactly one V2 row:

- Enter the bedroom count.
- Put the property size in `v2_gross_size_min`.
- Leave `v2_gross_size_max` blank.
- Put the price in `v2_price_usd_min`.
- Leave `v2_price_usd_max` blank.

The V2 indexer derives the post-level minimum and maximum values and falls missing maximums back to the minimums. Post `59052` confirms this pattern.

After writing `v2_units`, run the existing V2 reindexing logic or save through ACF so these derived fields are correct:

- `v2_price_usd_min`
- `v2_price_usd_max`
- `v2_index_flat`
- Per-row `v2_index_key`

Never hand-build an inconsistent index key.

The current indexer does not create separate post-level gross-size bounds. Validate sizes from the stored repeater rows and validate prices from the derived post meta. Do not fail an otherwise correct import by expecting size meta that the indexer does not produce.

## Structured ACF fields

### Facilities

- Name: `facilities`
- Key: `field_5ebd397220348`

Select only exact allowed values confirmed by the source. Do not assume common facilities.

Known allowed values include, among others:

- `24 7 security`
- `Basketball courts`
- `Child play areas`
- `Commercial space`
- `Gym`
- `Landscaped gardens`
- `Outdoor exercise area`
- `Recreation areas`
- `Underground parking`

Nearby infrastructure is not an on-site facility. For example, do not select `Metro station` merely because a station is nearby.

### Target buyer type

- Name: `target_buyer_type`
- Key: `field_target_buyer_type`

Allowed values:

- `Investor`
- `Family`
- `Luxury Buyer`
- `Citizenship Buyer`
- `Holiday Home Buyer`
- `Second Home Buyer`
- `Retiree`
- `Professional`

### Key advantages

- Name: `property_key_advantages`
- Key: `field_property_key_advantages`

Allowed values:

- `Sea View`
- `Bosphorus View`
- `City Centre`
- `Citizenship Eligible`
- `Metro Access`
- `Luxury Residence`
- `Hotel Residence`
- `Key Ready`
- `Payment Plan`
- `Family Concept`
- `Furnished`
- `Restored Building`

Only select advantages supported by the property facts.

### Other toggles

| Field | ACF key | Rule |
|---|---|---|
| `sold_out` | `field_5f8f36436f5b5` | Select only when confirmed sold out |
| `fp_check_box` | `field_66fea218a88d2` | Enable only when usable floor plans are attached |
| `prices_kd_cb` | `field_678914148ded3` | Enable only when its associated price-list feature is intentionally used |

## Taxonomies

Never create a new term merely because a neighbourhood name appears in the source. First list all existing terms and understand the taxonomy purpose.

Resolve terms from the live site before the first mutation. A safe importer should verify the taxonomy together with the exact slug or approved name, then use the resolved term ID. Hard-coded IDs may be used only when the live term is also checked. For example, the required Special term is `Project` with slug `project`, not “Projects”. If a broad region term cannot be resolved confidently, omit it and report the omission rather than inventing or creating a replacement.

### Property type

- `Residential` — ID `85`
- `Apartments` — ID `86`, child of Residential
- `Villas` — ID `88`, child of Residential

Select the parent and applicable child.

### Special

- `Featured` — ID `94`
- `Project` — ID `169`
- `Resales` — ID `180`
- `Special offer` — ID `216`
- `Citizenship` — ID `217`

Rules:

- New build: normally `Project`
- Individual resale: normally `Resales`
- Never assign both `Project` and `Resales`
- `Citizenship` requires explicit confirmation
- `Featured` requires an intentional merchandising decision

### Region

Regions are broad market areas, not individual neighbourhoods. Existing examples include:

- City Centre — ID `28`
- Old City — ID `223`
- West Istanbul — ID `31`
- Maslak — ID `107`
- Bosphorus — ID `26`

Do not create a neighbourhood-level region without explicit approval.

### District

Select both `Istanbul` and the correct district child.

- Istanbul — ID `226`

Verify administrative geography carefully. A neighbourhood may share its name with a separate Istanbul district. For example, Maltepe Mahallesi in Zeytinburnu must not be assigned the Asian-side `Maltepe` district taxonomy.

### Property tags

Use only relevant existing marketing tags. Examples:

- Istanbul Investment property for sale — ID `75`
- Property for sale in Istanbul City Centre — ID `73`
- Property for sale near Old City Istanbul — ID `222`
- Key ready apartments for sale in Istanbul — ID `76`
- Luxury Property for Sale in Istanbul — ID `78`

Do not use view, marina, forest, lake, villa, luxury or key-ready tags without factual support.

## Media

Important ACF keys:

| Field | ACF key |
|---|---|
| `main_image` | `field_5ebd265523532` |
| `main_gallery` | `field_5ebd0fb294ce0` |
| `floor_plans` | `field_5ebd0fc194ce1` |
| `video_file` | `field_66ffc7da4d97b` |

These fields require WordPress Media Library attachment IDs, not Google Drive URLs.

### Prepare listing images and SEO filenames

1. Select a lead image, distinct gallery views and the correct floor plans. Inspect the final crops at full size. Exclude obsolete prices, private unit identifiers, personal information and unauthorised branding. Strip sensitive embedded metadata. Keep originals unchanged.
2. Optimise working copies before transfer. Convert TIFF and other unsupported formats to JPEG or WebP. Use JPEG for any plan that will also appear in Latest Offers.
3. **Name each image for this listing before packaging.** Use a short, accurate English description combining the public location, property type and visible subject. Include bedroom count or layout when relevant to that image. Use lowercase ASCII, hyphens and the correct extension. Transliterate Turkish characters in filenames only. Use a short number to distinguish similar views when needed.
4. Pass that basename to WordPress as the upload filename, including the `name` passed to `media_handle_sideload()`. Check the stored basename and attachment URL after import. Account for WordPress collision suffixes. Renaming only the ZIP, attachment title or alt text leaves the image URL unchanged.
5. Write a readable attachment title and individual alt text describing what the image shows. Use correct local spelling and identify architectural renders. Avoid repeated keywords, unverified views and commercial project names unless specifically authorised for that field. Apply this rule to ZIP members, public paths, captions and metadata too.

| Example listing and subject | Upload filename | Alt text |
|---|---|---|
| Göktürk apartment, courtyard render | `gokturk-apartments-landscaped-courtyard.jpg` | Architectural rendering of the landscaped courtyard between apartment buildings in Göktürk |
| Göktürk apartment, plan | `gokturk-four-bedroom-apartment-floor-plan.jpg` | Floor plan of a four-bedroom apartment in Göktürk with a separate kitchen and three balconies |
| Riva villa, terrace photo | `riva-villa-garden-terrace.webp` | Garden terrace of a villa in Riva |

Adapt these examples to the actual listing. Avoid generic names such as `render-1.jpg`, `IMG_1234.jpg`, `60724.jpg` and `floor-plan.jpg`. For an already approved ZIP with generic names, preserve the transferred bytes and map each source to its descriptive upload name in the reviewed importer before sideloading.

### Transfer with Pera Media Uploader

Use [Pera Media Uploader](https://chatgpt.com/plugins/plugins_6b229197c2dc8191b992a5ea35badfea) (v1.1.0 or later) and the connected GitHub account for the mobile SSH workflow. No cPanel upload, new access token or production checkout is required.

1. Confirm the property ID and inspect its current media and offers. For a new listing, obtain the draft ID first. Prepare a listing-specific ZIP containing only the selected media and the reviewed, draft-specific WP-CLI importer. Map filenames to roles, order, titles, alt text and the intended offer in the importer. Keep secrets, source brochures and unrelated files out of the package. Git history can retain transferred content.
2. Test ZIP integrity and inspect its member list and importer. Exclude absolute paths, traversal, symlinks and unexpected files. Record the final ZIP size and SHA-256. Transfer the exact approved file from the workspace or saved files. The plugin supports JPEG, PNG, WebP, PDF and ZIP, up to 8 MiB per file, 20 files and 24 MiB total. Handle MP4 separately.
3. Follow the installed plugin instructions. If no file runner can access the original bytes alongside GitHub actions, continue in ChatGPT Work with the same saved file. Never invent a path, transcribe binary data or silently use a different storage service.
4. Verify the new `media/<job>` branch in `7mus7y-dotcom/pera-wp`, its commit and the exact `temporary-media/<job>/<filename>` path, byte count and Git blob hash. Check that only the requested files were added. If publication is uncertain, inspect the reported branch before retrying. Never merge a media branch, open a PR for it or change `main`.
5. Return the branch link, commit, path, size, Git blob SHA and SHA-256. Supply **one mobile-friendly SSH block** with the real values filled in. State separately whether GitHub transfer, server preflight, WordPress import and visual review succeeded.

### SSH handoff

Adapt the template to the actual package layout and importer arguments. Use the existing server clone and a fresh private directory outside the web root. Fetch only the temporary branch. Pin the download to the verified commit and stop on any error. Run only an importer you have reviewed for this exact listing.

```bash
(
  set -eu
  umask 077
  cd "$HOME/_work/pera-wp"
  branch='media/REPLACE_JOB'
  commit='REPLACE_COMMIT_SHA'
  path='temporary-media/REPLACE_JOB/REPLACE_PACKAGE.zip'
  digest='REPLACE_SHA256'
  work=$(mktemp -d "$HOME/pera-media.XXXXXXXX")
  trap 'rm -rf -- "$work"' EXIT
  git fetch --no-tags origin "refs/heads/$branch"
  test "$(git rev-parse FETCH_HEAD)" = "$commit"
  git show "$commit:$path" > "$work/media.zip"
  cd "$work"
  printf '%s  media.zip\n' "$digest" | sha256sum -c -
  unzip -tq media.zip
  unzip -q media.zip
  export PERA_IMPORT="$work/REPLACE_PACKAGE_DIR/import.php"
  test -f "$PERA_IMPORT"
  cd "$HOME/public_html"
  wp eval '$args=[]; require getenv("PERA_IMPORT");'
  wp eval '$args=["apply"]; require getenv("PERA_IMPORT");'
)
```

The two WP-CLI calls assume a read-only default and an explicit `apply` argument. Loading the real PHP file lets `__DIR__` resolve adjacent images. Store any rollback snapshot outside the temporary directory. Never run a site deployment, switch branches or pull media into the working tree.

### WordPress import and verification

- Before writing, check the exact ID, `property` type, draft status, internal identity, ACF keys, file signatures and intended offer. Stop on a mismatch or ambiguous offer. Follow the published-post approval and backup rules above for any separate published update.
- Register files through WordPress to generate attachment IDs and thumbnails. Use a stable listing-specific import key and content hash to reuse verified attachments on reruns. Avoid replacing unrelated media. Snapshot existing fields and offers before changing them.
- Assign the lead to `main_image` and the remaining distinct images to `main_gallery` in viewing order. The standard featured image may remain empty. Store the plans in `floor_plans` and enable `fp_check_box` (`field_66fea218a88d2`) only after verifying usable attachments.
- For a matching Latest Offers row, reuse its plan’s JPEG attachment ID in `_pera_latest_offers[row].floor_plan_id`. The admin save handler requires `image/jpeg`. Preserve all other rows, list and cash prices, notes, video settings and V2 fields.
- Read back the assignments, attachment files, public filenames, alt text, offer data and post status. On failure restore and verify the previous values and remove only unreferenced attachments created by this run. Never delete an existing listing during a media-only import.
- Give the editor the listing link. Check the hero, gallery order, legibility of plans and matching offer on mobile and desktop. Keep the draft unpublished.

## Map and location

The `map` field stores a structured ACF Google Map value, normally including:

- Address
- Latitude
- Longitude
- Zoom
- Place ID when available
- Administrative fields

Do not guess coordinates. Use a confirmed address or map pin. For privacy-sensitive resale listings, follow the user-provided level of precision.

## Video

YouTube fields include:

- `YT_video_checkbox`
- `yt_heading`
- `yt_video`

Enable the checkbox only when a valid video URL is present and relevant to that exact listing.

For an uploaded MP4, use the `video_file` ACF field and a valid Media Library attachment. The current single-property template accepts an attachment value and integrates the video into the property media experience. Do not rely on the legacy standalone apartment-tour section or set video toggles without a playable source.

## Translation workflow

The translation inventory currently includes published content only. Therefore:

- For an approved update to an existing published property, translate after the English fields pass validation.
- For a newly created draft, do not run translation yet. Record translation as a post-publication task and run it only after a human publishes the listing.

For a published property, preview the affected translation queue for that exact Property CPT post:

```bash
wp eval-file wp-content/plugins/pera-multilingual/tools/pera-translate-latest.php \
  dry-run status=all object_type=property object_id=PROPERTY_ID limit=5000
```

After reviewing the dry run, translate the missing and stale fields for that post:

```bash
wp eval-file wp-content/plugins/pera-multilingual/tools/pera-translate-latest.php \
  status=all object_type=property object_id=PROPERTY_ID limit=5000
```

Both `object_type=property` and `object_id=PROPERTY_ID` are required here. An ID alone is not unique across the translation inventory because a taxonomy object may have the same numeric ID as a post. Do not run an unfiltered site-wide translation merely to update one listing.

The tool accepts `status=missing|stale|all` and optional `object_type`, `object_id` and `field` filters.

## Validation checklist

Before handoff, verify:

1. Correct Property CPT ID and draft/published status
2. No published post was changed without explicit approval
3. Project-name confidentiality follows the default rule or a documented user-approved exception
4. Title and excerpt are accurate and non-generic
5. Required narrative fields are populated with valid HTML/plain-text conventions
6. Quick facts contain no more than five items and each item is no more than 100 characters
7. Highlights are concise and do not duplicate selected facilities
8. District analysis contains no more than two paragraphs and four sentences per paragraph
9. Investment analysis contains no more than two paragraphs and four sentences per paragraph
10. `property_developer_profile` is blank
11. FAQs contain no more than five question-and-answer pairs
12. No unsupported claims or inferred amenities
13. V2 rows match the current price/availability source
14. Resale maximum size and price fields are blank unless a genuine range exists
15. Derived V2 indexes match the repeater rows
16. Checkbox values exactly match allowed ACF choices
17. Taxonomies reflect administrative geography and listing type
18. `Project` and `Resales` are not both assigned
19. Citizenship, Featured, Key Ready and Sold Out are explicitly justified
20. Main image, gallery and floor plans use valid attachment IDs
21. SEO title and description contain no confidential name; any public compound name is explicitly approved
22. Uploaded video values resolve to playable media or a valid listing-specific URL
23. A published-post update has a verified rollback snapshot covering every changed value
24. For a published property, translation was filtered by both `object_type=property` and its exact `object_id`
25. For a new draft, translation is explicitly deferred until after human publication
26. A new post remains a draft; an approved existing post retains its original status
27. A fresh upload passed duplicate checks using its import key and relevant internal project-name records
28. Any relative delivery statement is clearly labelled provisional and its calendar-date assumption is documented
29. Any price derived from a per-square-metre rate uses one verified area basis and prints the formula basis
30. No price appears outside V2 or an approved Latest Offers pricing structure
31. Every resolved taxonomy term was checked against its live taxonomy and intended slug/name
32. A failed new import removed its incomplete draft rather than leaving partial data
33. Image URLs use listing-specific descriptive filenames and the correct floor plan opens from the matching offer when applicable

## Recommended execution pattern

1. Read-only audit of the target post and relevant ACF definitions
2. Check for duplicates using the proposed import key, internal project name and any supplied post ID
3. Present a field mapping and list missing facts
4. Obtain explicit approval before modifying any published post
5. Snapshot every value an approved published-post command may change
6. Resolve and validate required taxonomy terms before the first mutation
7. Complete every other preflight check before the first write
8. Write simple narrative fields
9. Write structured ACF fields using field keys
10. Assign validated existing taxonomy term IDs
11. Write `v2_units` and run reindexing
12. Follow the [media workflow](#media) to prepare SEO filenames, transfer the package and verify WordPress attachment IDs
13. Run automated validation and the applicable project-name audit
14. Remove a newly created draft if any required write or validation fails
15. For an existing published property, preview and process translations using both object-type and object-ID filters
16. For a new draft, record translation as a post-publication task instead of running it
17. Provide a concise visual-review checklist; do not publish a new draft

All importer commands should be idempotent: rerunning them should replace intended values rather than duplicate rows, galleries or taxonomy terms.
