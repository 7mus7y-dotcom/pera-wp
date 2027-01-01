# Pera Property API

This plugin adds a private REST API for English property drafts and reviewed edits. It starts disabled. It has no publication, post deletion, user, CRM, arbitrary metadata, remote download or code execution operation.

- [REST contract](openapi.json) and [ACF key inventory](fields.json)
- [Pera Connect setup](../../../docs/pera-connect.md)
- [Local tests](../../../tests/property-api/README.md)
- [Editorial and upload guide](../../../docs/pera-property-cpt-ai-upload-guide.md)

## Configure a staging site

1. Use 64-bit PHP 8.1+, WordPress 6.2+, ACF Pro with the site's property field groups and a working WP image editor. Check the live CPT, taxonomies and theme V2 indexer. The repository has no production registration of the property CPT or its five taxonomies. This plugin never registers substitutes. Use MySQL or MariaDB with InnoDB for the WordPress tables, named locks and access to table engine metadata.
2. Set up a writable private directory owned by the PHP worker with mode 0700, outside **all** web roots and shared aliases. Define `PERA_PROPERTY_STAGING` in wp-config.php with its absolute path. Keep it on a volume shared across workers, with a disk quota. Ensure WP-Cron runs hourly. Limit request sizes and rates at the trusted proxy before PHP parses uploads. Set PHP upload and POST limits with headroom for multipart overhead. Disable public error display, request-body logging, header logging and caching for this namespace.
3. Activate the plugin. Open **Settings → Pera Property API** as an HTTPS administrator. Create a credential and copy it once to the Pera Connect PROPERTY_TOKEN server secret. Enable API access and save. Test the token locally, then call `GET /health` through the connector to test the entire connection. Check `/schema` against the expected live groups. Resolve dependency failures and changed keys before writing. Enable creation, updates and media only as required. Leave published changes off unless explicitly authorised.
4. Rotation immediately invalidates the previous token. Update the server secret and refresh the Laravel configuration cache. Revocation or deactivation removes the stored hash. Cancel open imports before deactivating to clear private files. Historical snapshots and session records remain in the database until replaced or expired. Restrict backups like other unpublished listing data.

The base URL is shown in Settings. Use pretty permalinks and the canonical HTTPS host, normally `https://www.peraproperty.com/wp-json/pera-property/v1`. Behind a reverse proxy, configure WordPress to recognise TLS from the trusted proxy only. Redirects are refused. Every operation requires `X-Pera-Property-Token`. The isolated property-connector identity uses a random 256-bit token with a SHA-256 verifier, as in Pera CRM lead intake, with independent credentials and operation grants. WordPress Application Passwords authenticate a real user to other routes including account operations. This principal never authenticates as a WordPress user. Administrators use normal WordPress capabilities and nonces.

## Data model and investigation

The [ACF export reference](../../../docs/acf-field-reference.md) documents Projects, Units (V2 Test) and SEO helper fields. The child theme's `inc/acf-fields.php` registers the editorial group. The plugin checks name, key, type, repeater children and checkbox choices with ACF. Only allowlisted fields with matching registrations can be supplied. In particular, sold_out is an array containing the exact value `Sold out`, or an empty array. The developer profile is read-only and must remain blank. The Projects export and single-property template do not establish separate writable fields for developer, bathrooms, permits, payment schedules, neighbourhood or an external reference. Use only verified choices and location data. The reference displayed in `single-property.php` is the post ID.

The template reads main_image, main_gallery, floor_plans, fp_check_box, attachment alt text, map, completion_date and editorial fields. featured_image maps independently to WordPress _thumbnail_id. Video references use yt_video or an existing MP4 attachment. The guide mentions older toggles for video and KD lists. The current Projects export and single-property renderer do not establish those as current controls. Legacy price lists and price meta are excluded. `inc/seo-all.php`, `inc/seo-property.php` and `inc/schema.php` derive public output from stored SEO, FAQ and unit data. Use property_faq_text for listing FAQs. The shared seo_faq_v2 field is separately available where registered. Never submit raw JSON-LD.

The inventory and templates confirm district, property_type, special, region and property_tags. Select the parent and applicable child. Use live IDs for ambiguous names. The district alias Eyüpsultan → eyup is documented in [the entity registry](../../../docs/knowledge-catalogue/entity-registry.md) and must resolve on the live site. Project and Resales are mutually exclusive. Never assume eligibility, Featured status, facilities or geography.

`inc/v2-units-index.php` maintains bounds, bedroom tokens and per-row keys. USD integer prices are canonical. Site currency display remains downstream. One row per integer bedroom count, one row total for Resales with blank maxima. The included formatter correction preserves significant trailing zeros in gross areas. It does not backfill old records. If an existing index fails validation, review and resave V2 in WordPress before proceeding. Check existing unit links when reindexing. The separate `inc/admin/property-latest-offers.php` writer uses _pera_latest_offers. Individual offers need not represent the entire inventory. Review both price sources independently.

The repository guide describes temporary listing-specific WP-CLI importers, GitHub media branches and the published-only translation CLI. No reusable property CLI importer was found on main. This workflow uses none of those for draft creation. Pera WebP tools and native image metadata hooks remain active. Pera Multilingual handles translations separately. After human publication or approved English edits, preview missing and stale translations filtered to object_type=property and the exact ID as described in the guide.

## Requests

Use JSON objects except for uploads. The following synthetic example illustrates structure only. Resolve the actual hierarchy with `GET /taxonomies/{taxonomy}?search=...&page=1&per_page=50`. Verify source evidence and remove any unconfirmed content.

```json
{
  "property": {
    "project_name": "Example Internal Development",
    "title": "Garden apartments in Eyüpsultan",
    "slug": "garden-apartments-eyupsultan",
    "excerpt": "Apartments overlook a landscaped courtyard.",
    "about_this_project": "<p>The homes surround a shared courtyard.</p>",
    "property_type": ["Residential", "Apartments"],
    "district": ["Istanbul", "eyup"],
    "special": ["project"],
    "v2_units": [
      {"v2_bedrooms": 1, "v2_gross_size_min": 85, "v2_price_usd_min": 350000},
      {"v2_bedrooms": 2, "v2_gross_size_min": 125, "v2_price_usd_min": 480000}
    ],
    "offers": {
      "0": {"type":"1+1","gross_sqm":85,"net_sqm":65,"list_price":350000},
      "1": {"type":"2+1","gross_sqm":125,"net_sqm":95,"list_price":480000}
    }
  }
}
```

1. Read health, schema and terms. Search `GET /properties` using project_name (substring), title (exact), id or reference, district, status, import_reference and pagination. Only unprotected draft and published property records are available. Never infer permission to edit a match.
2. Send the proposed object to `POST /properties/validate`. This plugin requires the fields shown above except offers. Unavailable photographs and optional copy produce warnings. Dry runs perform no listing, term or attachment writes. Authentication counters and diagnostic audit entries are still recorded. Import validation additionally records its result.
3. `POST /imports` with project_name and a stable idempotency_key of 12–100 letters, digits, underscores or hyphens. Use an opaque job reference, never a credential. Supply a positive integer property_id only to target an existing record. The session expires in 24 hours. `GET /imports/{import_id}` returns status, media and validation state.
4. `POST /imports/{import_id}/media` once per image. Send file bytes in multipart field file, a unique lowercase reference such as plan1, descriptive filename such as eyup-one-bedroom-plan.jpg, title, alt and role. Optional fields are caption, description, SHA-256 checksum, zero-based order and offer index. Roles match the media fields. Send a JPEG for offer plans. Supply clean originals with sensitive embedded information removed. The connector re-encodes uploads without source metadata. Native uploads must pass extension, MIME, dimensions, decoder and size checks. Maximum 100 images per import, 20 million pixels, 8192 pixels per edge and the lower of the configured, server or 16 MiB limits per file.
5. Put `"main_image":"@lead"`, `"main_gallery":["@view1","@view2"]`, `"fp_check_box":true`, `"floor_plans":["@plan1"]` and `"floor_plan_id":"@plan1"` on the correct offer as applicable. Every staged image must be used. A lead may double as featured_image. Existing IDs must belong to the current record or be attached to a public property. Validate at `POST /imports/{import_id}/validate`. Preserve the submitted property and key order. Review changes and warnings.
6. Repeat the property object with the returned confirmation at `POST /imports/{import_id}/commit`. For an update include version too. A successful response includes the saved record and editor links. Check with `GET /properties/{id}`, `POST /properties/{id}/validate` with an empty object and `GET /properties/{id}/preview`. Editors must sign in to preview drafts. Inspect the actual mobile and desktop rendering, plan legibility, names, facts and gallery order. There is no publish operation.
7. To abandon an open session use `POST /imports/{import_id}/cancel`. Replay identical uploads or commit after transport failures. A conflicting body, changed media, reused project or stale version fails closed. If the session has expired, search by import_reference before restarting.

## Edits and recovery

Use `POST /properties/{id}/validate` with only the proposed property fields. Review the before/after values and media lists. Send the same payload plus version and confirmation to `PATCH /properties/{id}`. Use the targeted import workflow for new bytes. Published updates and rollback also require the enabled published permission and `confirmed_property_id` equal to the URL or session target. The digest binds the exact diff to the version. A connector must separately obtain human consent naming the post and proposed changes. Keep ChatGPT write confirmations enabled.

Omission preserves existing values and represents unknown data on creation. Null is invalid. Use an empty string for optional text, false for switches, zero for individual media removal and an empty list for galleries or checkbox sets. Galleries replace the ordered ID list. Always include retained items. For offers, `{"property":{"offers":{"1":{"cash_price":470000}}}}` changes only the second offer. Append at the current length. Deletion and sparse appends are rejected. V2 is a full row set and must retain existing bedroom counts. To change availability use the documented sold_out choices. Mark completion with a real Ymd date. Never infer a calendar date from provisional marketing text.

One verified snapshot per edited listing is kept in a non-autoloaded option. To inspect it send `{"rollback":true}` to the existing validation endpoint. Send the returned version and confirmation to `POST /properties/{id}/rollback`. Recovery is refused after intervening changes. It restores exact affected meta, relationships and content. Modification timestamps advance. Committed attachments remain available because another listing may now share them.

Operations take an advisory lock. Writes use InnoDB row locks, a content version, editor lock check, transactional draft or update, read-back checks and rollback on failure. Unique upload directories isolate generated files. Recovery removes only this transaction's files after database rollback is verified. Private staging cleanup retries via WP-Cron. If recovery fails, disable writes, retain the request and session IDs, inspect the database and upload directory and restore from a verified site backup if necessary. Never delete files solely by filename. A process kill, external hook side effect, offloaded storage, implicit database commit or persistent cache may require operator reconciliation. Test these with the site's real plugins before enabling production. Limit batches to fit host timeouts.

Expect HTTP 400 for malformed input, 401 for authentication, 403 for denied grants, 404 for inaccessible objects, 409 for conflicts, 413 for limits, 422 for failed validation, 429 for throttling and 5xx for dependencies or write failures. WordPress can return its native error envelope before dispatch. Authenticated requests are limited to 120 per minute, failed attempts to 15 per minute per bounded IP hash bucket. Settings shows the latest 100 events, without request bodies, bearer secrets or headers.
