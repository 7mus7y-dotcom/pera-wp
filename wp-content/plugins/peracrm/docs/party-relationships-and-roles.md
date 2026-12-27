# CRM Lead/Client and role model (Trello #296)

## Behavior

- Relationship is stored in `_peracrm_relationship`, with exactly `lead` or `client`. New CRM contacts start as leads. Authorized staff can convert in either direction on the client workspace; a change is recorded as `relationship_changed` with previous and new values, actual actor and the activity timestamp. A relationship change never creates, edits or deletes a deal.
- Existing records are not bulk migrated, audited or corrected. Until a relationship is explicitly selected, the old completed-deal classification is retained. Ordinary deal writes that could change that inference pin the previous relationship first. Historical transactions, sale totals and commissions are not rewritten. A new real deal does not automatically convert an explicitly classified contact.
- `_peracrm_client_type` remains the primary pipeline selector. `_peracrm_role_types` stores business role membership. Investor, Citizenship and Lifestyle are mutually exclusive Buyer categories, separate from Seller/Landlord/Agent roles. A primary change retains other roles; an additional-role save can remove a non-primary role. The primary role always remains included.
- One contact may appear in multiple role-filtered lists. The relationship and total client count do not count a contact multiple times. The existing buyer board still uses primary Buyer membership; other roles do not create additional stages or pipelines.
- When someone holds both Seller and Landlord roles, the property workspace can add both sale and rental instructions. Existing instructions and individual saved panel preferences are not deleted.
- Header search supports exact numeric record IDs, with a plain number prioritizing an accessible matching ID and `#12345` returning an exact ID only. List search accepts record IDs within the selected scope. CRM advisor access restrictions continue to apply. The REST lead/client collections retain completed deal counts as transaction data and include relationship, primary type and role membership.

## Review before deployment

1. On an isolated or staging site, create a synthetic lead, convert it to Client, and convert it back. Confirm its deals and commissions never change and both audit events show the logged-in staff actor, timestamp and transition.
2. With an older synthetic contact whose classification previously depended on a completed deal, confirm the existing classification does not change simply by installing the update. Check a later deal update preserves its previous classification.
3. Add Landlord to an Investor record without changing its primary role. Check Buyers and Landlords filters, and the exact record count. Change primary to Landlord, confirm Investor remains, then remove only the secondary Buyer role. Check no deal/property/note history is removed.
4. As a Seller and Landlord, confirm the combined property-instructions panel supports both instruction types and shows historical records; verify mobile layout and persisted visibility settings.
5. Search an assigned record by number and by #number in the header/list. Repeat as a different advisor; restricted records must not appear. Check existing email and phone searches.
6. Confirm the repeat-enquiries counter hugs one- and multi-digit values at mobile and desktop sizes.
7. Verify lead/client API pagination and actual completed-deal counts with synthetic contacts in both classifications.

No live record audit is required or included. Existing records and existing application data are intentionally preserved.
