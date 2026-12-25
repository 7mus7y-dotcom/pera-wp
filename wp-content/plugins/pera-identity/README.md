# Pera Identity

## Browser connections for Pera Property

Deploy matching Core, Identity and theme updates. Activate Pera Core and Pera Identity through Plugins. On the single www.peraproperty.com site use Settings → Pera Identity with the two separate codes generated under Identity → Connections. Requires HTTPS, Sodium and no legacy PERA_IDENTITY_ENABLED constant. The first-party pairing stores encrypted credentials under the site's salts. Changing salts requires re-pairing. Disconnect centrally before replacing clients.

Approve each employee in Identity. New staff are provisioned on first sign-in. For an existing dedicated staff member, use Settings → Pera Identity, verify both IDs and confirm with your local WordPress password. The matching staff member has ten minutes to sign in via Identity. Only then are local sessions and legacy access ended. Mixed roles and public clients remain excluded.

For your own administrator address, enable Super Administrator in Identity, then use Link my administrator account in WordPress. Enter your Identity subject and current WordPress password. Sign out of WordPress and open the paired CRM or Website app within ten minutes. Verified email, subject and live Super Administrator status must match. The two apps share a new scoped staff profile without a separate mailbox. The unrestricted local WordPress account stays independent for recovery. Removing Super Administrator blocks that scoped profile. Never share passwords or pairing codes.

CRM own enables the normal advisor desk. Team adds assignment and reporting. Manage adds operational logs and export permissions. Website edit opens WP Admin with own post editing and uploads. Publish adds own publishing. Manage adds pages, categories and others’ content. Site settings, plugins, themes, users and security stay with independent WordPress administrators. No global administrator role is granted. End a WordPress session before switching between applications. An unverified session, changed level, disconnect or revocation denies the next request.

## Legacy installation

Phase 3C is an opt-in adapter for a single HTTPS WordPress installation with Pera Core's dedicated staff role. It does not enroll users, copy passwords, edit roles or import records. Keep the emergency administrator local. Public clients, leads, legacy roles and multisite installations cannot be linked. WordPress staff password login remains independent.

## Staging setup

1. Use an isolated installation with the updated Pera Core and the required local apps (PeraCRM and/or Pera Manage). Install and activate pera-identity. Its login options stay hidden without configuration.
2. In Laravel Identity use the Phase 3C registrations in docs/STAFF-SSO.md. Set each public origin exactly, without a path or trailing slash. The adapter expects a root installation with pretty permalinks. Exclude /staff-identity/* and /login/ from caching, query-string logging and analytics. Enforce HTTPS, host-only cookies and rate limits at the edge.
3. Configure the constants below from a server-side secret store before WordPress starts. Each client needs its own secret. Omit an unused pair. Do not save credentials in Git.

```php
define('PERA_IDENTITY_ENABLED', true);
define('PERA_IDENTITY_ISSUER', 'https://account.example.test');
define('PERA_IDENTITY_CRM_ID', getenv('PERA_IDENTITY_CRM_ID'));
define('PERA_IDENTITY_CRM_SECRET', getenv('PERA_IDENTITY_CRM_SECRET'));
define('PERA_IDENTITY_WEBSITE_ID', getenv('PERA_IDENTITY_WEBSITE_ID'));
define('PERA_IDENTITY_WEBSITE_SECRET', getenv('PERA_IDENTITY_WEBSITE_SECRET'));
```

4. Independently confirm the existing WordPress staff ID, Laravel issuer and numeric subject on the **Staff account linking** panel. Ensure the person has a verified Identity account, the relevant grant, and active local staff permissions. A CRM user needs Clients → View. Website users need the Website grant and the appropriate local content modules. Use the verified IDs with WP-CLI.

```sh
wp pera-identity link WORDPRESS_USER_ID IDENTITY_SUBJECT
```

No automatic email matching. Record ownership and employee restrictions stay in WordPress. Identity verifies the selected application and returns the matching application code at token exchange. User IDs, per-client assignments, read/edit permissions and local record ownership remain under local policies. Identity's granular child permissions are not synchronised.

## Acceptance and recovery

Start signed out of WordPress. Choose the requested application on the Identity dashboard or /login/. CRM opens /crm/ and Website opens /manage/. A 15-minute WordPress session is limited to one module. Sign out of WordPress before switching. Verify both permitted and denied actions, including the other app's routes, API and workspace switcher, on the actual staging theme. Test expired, paused and unlinked staff, and confirm independent administrator and public logins. Test the real pair before production.

Removing the upstream grant blocks the next federated request and future Identity logins. Local WordPress sessions remain separate. For immediate removal pause the dedicated staff account in Core, remove its Identity grants and run the following command. Unlinking ends **all WordPress sessions** for that staff member.

```sh
wp pera-identity unlink WORDPRESS_USER_ID
```

Disable PERA_IDENTITY_ENABLED to reject federated sessions while keeping local sign-in. Keep the updated Core session gate installed. Unlink accounts and terminate sessions before rolling back Core. Deploy Identity 3D first. The Core gate checks the linked subject and app via HTTPS POST /oauth/session-status on each federated request. A revoked, expired or unverifiable session loses its WordPress token. Existing pages stay open until another request. Check that the issuer forwards Authorization to PHP and exclude headers, response bodies and session metadata from logs. Local WordPress sessions remain separate.

## Tests and dependency

The isolated WordPress CI fixture uses separate CRM and Website client credentials, synthetic RSA-signed responses and WordPress session cookies. No production data or real issuer is used. The dependency under vendor/php-jwt is the RS256/JWK subset of firebase/php-jwt v7.3.1 (googleapis/php-jwt commit 3fa0862d301f0a84395ae359332315206ae64bf3), scoped to Pera's namespace to avoid autoloader collisions. The upstream BSD-3-Clause licence is included. Review upstream security releases when updating the Portal's matching dependency.
