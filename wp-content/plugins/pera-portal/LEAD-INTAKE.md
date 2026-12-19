# Portal lead intake and client profiles

Open **Portal → Clients → New lead**. A live contact check shows only accessible records. A new client profile can include nationality, country, language, marketing consent evidence, campaign attribution, temperature, purchase plans and apartment requirements. Open an existing client to inspect the latest 100 enquiries and edit their current requirements. The latest 30 unread items are available in Clients. Marking an item read clears it for the team.

## Incoming website leads

Use a trusted website backend or integration service to send an authenticated JSON POST to `/wp-json/pera-portal/v1/lead-intake` over HTTPS. Keep credentials on the server. No public route, automatic connector, new user or outbound message is enabled by installation.

For a dedicated integration account, grant only the additional capability `pera_portal_submit_leads` to a basic WordPress user without Portal or CRM access. Configure `PERA_PORTAL_INTAKE_ADVISOR` in wp-config.php as the integer WordPress user ID of an active Portal advisor. Create a WordPress application password for the integration account on that installation. Use the username and application password with HTTP Basic authentication. Revoke that application password to disconnect the integration. The endpoint ignores the integration user's submitted advisor. A signed-in Portal manager may submit using the standard WordPress REST nonce and an optional eligible advisor ID. New leads default to that manager when no advisor is specified.

Example JSON for a form backend

```json
{
  "external_id": "website:enquiry:12345",
  "name": "Example Buyer",
  "email": "buyer@example.test",
  "source": "Website",
  "medium": "cpc",
  "campaign": "Launch",
  "ad": "Residence tour",
  "creative": "Garden video",
  "language": "English",
  "layout": "3+1",
  "currency": "USD",
  "budget_max": "1500000",
  "payment": "Instalments",
  "floor_min": "6",
  "view": "Sea",
  "message": "Please arrange a viewing."
}
```

- Required fields are external_id, name and either email or phone. Send strings for all fields except the optional numeric manager-selected advisor ID. Use an international phone number with its country code. No country is inferred.
- Use one stable external_id per submission per integration user. Prefix it with the upstream system. Retrying the same payload returns the same acknowledgement. Reusing the ID for a changed submission returns 409. A new genuine enquiry must have a new ID.
- A successful response is `{"accepted":true}`. No client data or match result is returned. Correct 400 validation errors, check authentication and permissions for 401/403, and verify configuration and storage on 503 before retrying.
- Optional text fields also include nationality, residence, block, orientation, purchase_timing and consent_reference. Budget limits are budget_min and budget_max with TRY, USD, EUR or GBP. floor_min and floor_max take whole levels. net_min is in square metres.
- Use Yes or No for balcony, terrace and citizenship. Payment accepts Cash, Instalments or Flexible. Purpose accepts Investment, Own use or Both. Temperature accepts Hot, Warm or Cold. Omit unknown values.
- marketing_consent accepts Granted, Declined or Withdrawn. Granted requires a consent_reference with the date and evidence. A repeat refusal or withdrawal updates the linked profile. A repeat opt-in is retained for manual review. This module sends no marketing messages.

## Ownership and review

Email matches ignore case. Telephone matches ignore spaces, dots, parentheses and hyphens, and treat +, 00 and an international number without a prefix as equivalent. A single match retains its owner, primary contact details, pipeline stage and original attribution. Incoming data is stored separately. An advisor requesting a different owner or a phone and email pointing to different records creates a manager review item. Managers should verify the identity before linking. Linking records the enquiry on the selected client without merging clients. Review shows the oldest 20 pending items. The API never automatically consolidates previous duplicates.

## Deployment checks

The first init after installation adds two site-prefixed InnoDB tables, pera_desk_profiles and pera_desk_enquiries. Existing records stay in place. There is no historical backfill. The profiles table reserves client 0 for a transaction lock to serialize identity checks. Confirm CREATE privileges and transactional storage on staging. Include both tables in backups and personal data retention procedures.

Test an employee, manager and dedicated integration user. Verify contact restrictions, live search, repeated delivery, concurrent first enquiries and conflicting ownership in MariaDB. Confirm the web server forwards authentication credentials and that the form backend retries with its original ID. Test against staging before connecting any live campaign.
