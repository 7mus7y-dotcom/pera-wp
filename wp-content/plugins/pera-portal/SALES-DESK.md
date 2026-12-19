# Portal sales desk

Open **Sales desk** on the Portal landing page or in a building. Everything runs in the Portal plugin. No PeraCRM client records or inboxes are imported.

## Advisor workflow

1. Search by phone, email, name, client number, lead source or campaign before creating a client. Use **New lead** for a new enquiry. The source and campaign are entered manually.
2. Set the stage as the sale progresses. Available stages are New lead, Contacted, Qualified, Appointment, Visited, Proposal, Reserved, Sold, Lost and Dormant. Stages are maintained by the advisor. Changing stage does not lock inventory or confirm a sale.
3. Add notes, call outcomes, contact history, appointments or follow-ups. **Schedule** shows the next 100 pending items, including overdue items. Times display in the browser's time zone. Complete or cancel an item to record its outcome. There are no external calendar invitations or background reminders.
4. **WhatsApp**, **Call** and **Compose email** launch the device's communication apps. Log incoming and outgoing conversations in the activity form. No credentials, automated sends, mailbox polling or message synchronisation are used.
5. From the landing page select a building and **Start viewing**, or choose **Use in viewer** inside a building. The active client's saved shortlist replaces the current viewer selection. **Save shortlist** explicitly replaces the saved list after confirmation. Use **End session** between customers.
6. The selected client is linked to new quotes and new holds. The client's name appears on the client-facing quote. The sales desk does not copy email or phone into that quote. **Log discussion** records the payment terms discussed without issuing an offer. A quote remains a frozen record. Comparison links still carry only unit IDs and viewer filters.
7. Open **Reports** to compare current pipeline counts by assigned advisor and by source and campaign. The sold percentage is the number currently in Sold divided by the group's client count. These are current ownership figures, not a commission statement or historical sales credit.

## Access and installation

Portal advisors see their own client records, activity, schedule and reports. Portal users with manage_options or pera_portal_manage_clients can see the team, filter by advisor and reassign clients. Reassignment transfers the client's pending tasks. Existing reservations keep their original advisor and manager controls. Access to public quote links already issued remains governed by the quotation system.

The existing Portal access helper can reuse CRM roles or operate with WordPress capabilities. No new role or capability is granted automatically. There is no theme dependency or mandatory CRM service.

On first initialisation the plugin creates the InnoDB tables pera_desk_clients and pera_desk_activity using the site's WordPress table prefix. Include them in backups, access controls, migration and record-retention procedures. Client links use _pera_quote_desk_client metadata on new quotes and a reserved PORTAL: reference on new holds. The database stores client contact details and notes. Avoid putting sensitive data in activity text or reference codes. No client information belongs in a shared page cache.

## Verification

Run php tests/desk.php for SQLite-backed access, reassignment, task, reporting and record-link checks. Run python tests/desk_browser.py with Playwright and Chromium for the UI and viewer integration. The CHROMIUM environment variable can point to an installed browser.

On staging, confirm schema creation, staff permissions, two separate advisor sessions, a reassignment, a linked reservation and a quote rendered by WordPress. Check that public quote output contains only the intended client details. Test the production theme and the separate-installation capability configuration before rollout.
