# Portal reservations

## Sales office workflow

Choose a published unit and enter a customer reference, for example the ID from your own CRM. Do not enter names, contact details or payment credentials. The reference is a label only. Portal does not search, create or update CRM records.

- A Portal advisor can place a time-limited hold or release their own unapproved hold with a reason. The server supplies the advisor identity, time, price and currency.
- A manager can reject a hold with a reason or approve it. Approval optionally records an amount already received and a receipt reference together, in the list currency. The amount must be positive and no greater than the list price. The payment-plan upfront amount is a commercial term, separate from this receipt.
- Approval ends the expiry timer. Only a manager can release an approved reservation. Release records a reason and makes no financial transfer. No collection, refund or payment reconciliation runs here.
- A price or currency change blocks approval until the terms are reviewed and the unit is held again. An active hold or reservation blocks quote creation for unrelated advisors. A quote alone never locks a unit.
- At sale, mark the underlying inventory sold before releasing the approved reservation with the sale reference. A release never marks inventory available or reverses a sold status.

Open **Portal → Reservations** in WordPress for active claims and the latest 100 events. Open a unit from the list for actions. Other advisors see ownership and expiry, while only the assigned advisor and managers see the client reference, receipt and notes. Unit history shows the most recent 50 events subject to those permissions.

## Configuration and separation

The manager can change the default 24-hour hold to 1–720 hours for future holds. Management requires both Portal access and either manage_options or pera_portal_manage_reservations. Grant the latter to the appropriate sales office manager. No existing role or CRM database is modified.

The existing Portal access helper may reuse PeraCRM permissions. With no CRM, use Portal's dedicated capability mode and assign access_pera_portal to sales staff. Administrators retain access. This feature uses WordPress users and the plugin's inventory, REST routes, views and styles. It needs no Pera theme, CRM client schema or external booking service.

## Storage and updates

The first WordPress initialisation installs the per-site InnoDB table with the WordPress prefix followed by pera_portal_reservations. The installation account needs CREATE permission. Include this table and the Portal options in migrations and backups. Deactivation unschedules cleanup and retains data. Retention and any receipt corrections should follow the office's record-keeping policy.

The unit row is locked inside a transaction. A unique nullable live_unit key allows one live claim alongside historical events. Each change closes the previous live key and inserts a linked event. An outdated event ID cannot approve or release a replacement hold. Use InnoDB for the WordPress posts and postmeta tables. Database failures block new holds.

Expiry is checked on availability reads and before each change, independently of WP-Cron. A five-minute cleanup job records expired events in batches of 100. A visible viewer checks every 15 seconds and on returning to the tab. Live claims appear as reserved in search, 2D, 3D and comparisons. Base inventory and CSV retain their underlying status so expiry never overwrites a sale. The Units Manager labels locks separately. The reservation desk remains authoritative for holds.

## Verification before live use

Run php tests/reservations.php for SQLite-backed transition tests. Run the Playwright suite in assets/src/explorer/smoke.py with Chromium. The fixtures simulate API responses and do not prove MySQL locking.

On a staging WordPress site with MariaDB and two advisor logins, open the same available test unit in both sessions. Submit different references simultaneously. Confirm exactly one active row, a conflict for the other advisor and no client details visible to that advisor. Verify approval, stale decisions, owner restrictions, release, expiry with delayed cron, and a fresh hold after expiry. Check the server and any CDN bypass caching for Portal REST inventory responses.
