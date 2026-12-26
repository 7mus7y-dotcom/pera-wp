# My Pera • Phase 1

Deploy the plugin, CRM services and matching child theme together. Activate on the public website only with `wp plugin activate pera-client-accounts`. Keep WordPress general membership registration off. This form has its own verification workflow. Pera Identity remains for staff.

Activation creates missing register, client-login, client-forgot-password, client-portal and my-favourites pages and the lead role if missing. Review existing pages for publication, template assignment and slug conflicts. Keep these five paths out of full-page and CDN caches. Set PERA_TURNSTILE_SITE_KEY and PERA_TURNSTILE_SECRET_KEY in wp-config.php and check outbound mail. No secrets belong in this repository.

The plugin owns PHP account handlers and favourites storage. The Pera child theme supplies the five page views, card rendering, navigation and browser UI. Recovery uses the branded request form and WordPress core reset flow. Existing IDs and pera_favourites metadata stay in place. Deactivation hides account routes, keeps the installed favourites module and pending-login guard available to this theme, and retains data. Roll back the whole release together.

Verified public registration calls Pera CRM with website_registration and enquiry. Inspect users with pera_registration_sync=pending for ambiguous addresses or conflicting ownership. Resolve links in CRM before the next login retry. Advisor sharing copies up to 50 saved properties through the existing additive CRM relation. It does not erase historical CRM entries. pera_marketing_opt_in records a preference only. There is no campaign or alerts subscription in this release.

## Staging acceptance

1. Save two properties as a guest, submit an enquiry without registration, then register on mobile. Confirm terms, optional marketing, failed challenge handling and mail delivery.
2. Check login before verification, resend, verify the new link once and sign in. Confirm one lead, one registration event and no staff role. Repeat with an existing contact, duplicates and a staff address.
3. Check the dashboard count, second-device login, removal and undo. Sign out and check another account on the same browser. Import legacy browser data only on a trusted device.
4. Edit preferences, opt in and out of sharing, test an incorrect current password, change password and verify session revocation. Test forgotten password and staff Identity login separately.
5. Check desktop and mobile navigation and translated paths, including country-restricted properties.

Run php tests/accounts.php and node tests/favourites.js from this directory. They use isolated fixtures.
