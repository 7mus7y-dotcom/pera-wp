# Sales office release candidate

This build combines the Portal roadmap through Phase 14. It is a staging candidate. Do not use it for real contracts, communications or customer records until the staging checks below are complete. Use one dedicated WordPress installation and database per independent sales office. Developments on a shared site are organisational groups with shared management access.

## Installation and updates

1. Use PHP 8.2 with DOM and ZIP, a transactional MariaDB or MySQL database, HTTPS and pretty permalinks. In the plugin source directory run `python3 tools/package.py /private/pera-portal.zip` with a new output filename. The ZIP contains the runtime and the compiled JS assets. To rebuild Three.js bundles use `sh assets/src/explorer/build.sh` with Node and npm on a build machine.
2. On a dedicated site define `PERA_PORTAL_ACCESS_MODE` as `dedicated_cap` in wp-config.php. Existing Pera installations retain their current access mode unless configured. Avoid loading a plugin twice through an MU loader and normal activation. Activate the plugin and visit `/portal/?office=setup` as a site administrator. For a pre-existing MU loader save the permalink settings once.
3. Preview and save the office name, logo, sign-in image, colours, fonts, button shape and default appearance. English and Turkish navigation and common controls are available. Operational messages, many forms, stage values, emails, reports and the viewer still contain English. The public site language is unchanged. New quotes capture the office name, logo URL, colours and fonts at issue time. Existing snapshots are unchanged.
4. Review staff and role assignments. Keep reception, developer and agency users on a single dedicated role. A separate privileged role can grant additional access. Delegate only the access needed. Set the site time zone before creating appointments.
5. Follow INVENTORY.md, ARCHITECTURE.md, PAYMENTS.md, RESERVATIONS.md, LEAD-INTAKE.md and LEAD-ROUTING.md. Use a server scheduler for time-sensitive WP-Cron jobs. Exclude Portal pages and REST responses from shared caching.

## Sales desk

- Managers can move leads on the board or by stage selector. Employees see and move their assigned records. Time in stage uses the last recorded stage transition or creation date. Stage changes alone never sign a sale or reserve inventory.
- Open a client with requirements to find published available apartments. Matching uses currency, prices, levels, layout, view, orientation, block, area, balcony and terrace. There is no foreign-exchange assumption. Validate payment and citizenship requirements separately. Use View or Shortlist. Results rely on accurate inventory metadata.
- Calendar offers day, week and month views in browser time. Use the client record to add appointments and tasks. Task rules can schedule internal follow-ups after selected events. Log a missed appointment explicitly. No unattended emails, calendar invitations, automated calls or external push reminders run by default.
- Reception checks in a visitor by international phone number. An existing advisor takes priority. A new visitor needs an advisor. Check-in creates a CRM enquiry. Start and finish the meeting on the reception screen.
- Create an external agent through Staff accounts and link the account to an agreement in Agencies. The latest agreement governs new requests. Registration alone does not grant protection. Manager approval records a protected period, capped by agreement expiry. A phone number can have one current registration. Review conflicting names manually. No commission is paid automatically.
- Lead imports accept the supplied CSV headers and first-sheet XLSX format. Use stable external IDs, one importing manager account and batches of at most 100. Imported records enter the regular intake and routing flow. Test with synthetic records first.

## Channels

All channels default to disabled. Configure only required keys in a server-side `PERA_PORTAL_CHANNELS` array in wp-config.php. Never commit production credentials. Store secrets outside the public document root and retrieve them from your hosting environment.

| Setting | Meaning |
| --- | --- |
| website | Boolean enabling the [pera_enquiry] shortcode. The form records UTM parameters, gclid and fbclid on the form page. Configure routing or the integration advisor first. |
| email | Boolean enabling explicit outbound email via wp_mail. Configure a mail transport separately. |
| version | Graph API version selected for the connected Meta app, including its v prefix |
| app_secret, verify | Meta application secret and a separate webhook verification token |
| page_id, page_token | Page ID and token with access to the subscribed lead forms |
| phone_id, wa_token | WhatsApp Business phone ID and messaging token |
| templates, template_language | List of approved parameter-free template names and configured language code |

Meta callback path is `/wp-json/pera-portal/v1/meta-webhook`. Configure leadgen and messages subscriptions in the relevant app. Verify signed inbound data against the correct page and number with test accounts. Native Meta lead retrieval expects standard full_name or first_name and last_name, phone_number or email fields. WhatsApp ingests text and logs the type for other media. Delivery updates depend on provider callbacks. Outgoing template and email actions require recorded marketing consent and explicit confirmation. An accepted send is not proof of delivery. Reconcile provider records before retrying uncertain sends.

Use the existing authenticated lead intake API for other form backends, forwarded email and external applications. This release does not provision advertising accounts, sync an IMAP mailbox, ingest advertising spend automatically or supply a VoIP provider. The website form includes a basic IP throttle and nonce. Test reverse-proxy handling, anti-spam controls and consent wording on the actual website before publication.

## Contracts and reports

Use Contracts to convert an approved reservation linked to a Portal client. A manager confirms the signed contract reference, price, commission rate and first due date. A discount requires a reason. The recorded deposit is applied once. Equal monthly instalments allocate remainder cents to the earliest payments. The due date clamps to the end of shorter months. Contract references and receipt references within each contract must be unique. The register records payments, releases cancelled stock and permits recorded refunds against cancelled receipts. Cancelling the last active contract returns a Sold CRM record to Proposal. Check the ledger manually before issuing any real refund. This is an operational register without e-signatures, payment processing, tax filings or bank reconciliation.

Performance distinguishes signed active contracts, cancellations, cash ledger movements and current inventory. A reservation deposit appears in the sales ledger once converted with the original deposit date. Sales velocity is the active signed count normalised to 30 days. Commission is a gross estimate using the signed rate. Campaign names are matched literally. Enter advertising expenses manually per currency. ROAS is signed value divided by recorded spend. It does not estimate net profit. Developer accounts receive aggregates only. The daily cron hook archives the previous week once, retaining the stock snapshot as of generation time. Management breakdowns are available on live reports.

## Presentation

Upload or host authorised HTTPS media, then choose Configure media. Supply a self-contained textured GLB, image links for alternate day/night and furnished/unfurnished views, a tour URL and an optional masterplan. Select a point on the masterplan to place a building marker. Supply real room images, window photographs and measured geometry as described in ARCHITECTURE.md. Enable cross-origin hosting for GLB assets. The lighting switch is illustrative. The viewer does not create photorealistic project assets, editable furniture models, CAD conversions or verified sunlight studies.

Share a selected slide from Presentation. The guest link grants access to that slide stream for 30 minutes. Each presenter has one active session. A new session supersedes the previous one. End session revokes access. Guests poll every four seconds. Camera motion, external tours and staff data are not streamed. Treat media URLs as accessible to invitees. Replace any media a viewer should no longer be able to retrieve separately.

## Recovery and release checks

From the WordPress root on a dedicated single site, run `bash /path/to/tools/site-backup.sh backup /private/new-backup`. The destination must be outside the public site. Store the entire directory privately with encryption and separate backups of wp-config.php, hosting configuration and secrets. The archive contains the full database and wp-content including other plugins, credentials and personal data. Pause writes during backup. For recovery, rehearse on a disposable same-URL isolated clone with external delivery disabled. After validating the archive and target, the command is `bash /path/to/tools/site-backup.sh restore /private/new-backup --replace-dedicated-site`. It replaces wp-content and imports the full database. A pre-restore backup is created. Failure can leave maintenance mode enabled. Check logs and retained backups before bringing the site back online. Do not run it on a shared Pera installation.

The CLI and browser fixtures verify selected workflows with SQLite and simulated WordPress data. Before production, verify real WordPress activation, existing ACF data, separate role logins, concurrent database locks, backups and restoration, mail and webhook retries, cron timing, physical touchscreen performance, contract calculations and cancellation controls. The code review and fixtures do not constitute an independent production security audit or load test. Profile large inventories, the stage queries, the reporting scan and concurrent remote polling against representative staging data.

## Phase 14 appearance checks

The standalone Portal supplies its own styles, Montserrat files, logo and icon sprite. The default palette and controls follow Pera Property. The bundled font subsets use system fallback for missing glyphs. Keep the font licence with the distribution. Embedded viewers retain the compatibility stylesheet.

- Test the office with the Pera child theme and a stock WordPress theme. Check the sign-in page, mobile menu, compact navigation, client search, unit filters, calendar, reports, viewer and presentation on a phone, tablet and desktop. Check that the site header and unrelated pages retain their own styles.
- Confirm custom branding survives the upgrade. Check a bright primary colour and the saved logo on dark surfaces. Appearance and menu overrides persist in the current browser. Use a fresh browser profile to test the office default.
- Check the print preview of a report and an old and new quote with real plans. Compare prices and terms with the saved records. Keep previous logo URLs available for issued quotes.
- Purge asset caches and verify font and SVG loads from the plugin directory. If the site rewrites assets to a separate CDN origin, check external SVG references in the browser.
