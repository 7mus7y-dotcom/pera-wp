# Phase 9B · Lead routing and first responses

## Setup

Managers and site administrators with Portal access can open **Lead routing**. The defaults preserve direct assignment, leave automatic reassignment off and monitor new enquiries around the clock. Existing enquiries are not backfilled. Enabling automatic routing replaces the configured intake advisor for new integration leads. Keep the Phase 9A advisor configured for when routing is disabled.

1. Set each participating advisor to **On duty** or **Off duty**. **Outside rotation** excludes an advisor from normal matching. A designated overflow advisor can be outside rotation. An off-duty advisor cannot receive automatic assignments. Managers maintain availability manually.
2. Enter comma-separated languages and campaign names. Leave a field blank for any value. The match uses trimmed, case-insensitive names. Both fields must match if both have restrictions. An advisor with both matching fields takes priority over language only, then campaign only, then a general advisor.
3. Choose the overflow advisor for cases with no eligible match. If this user subsequently loses access and no rule matches, intake returns 503. Retry with the original external ID after correcting the roster.
4. Choose whether to count only working time, then check the WordPress site time zone, working days and opening interval. The optional working calendar supports one interval per day without overnight shifts. For example, with 09:00–18:00 Monday through Friday, a Friday 17:53 enquiry with a 15-minute target is due Monday at 09:08.
5. Enable automatic routing when ready. Enable **Reassign unanswered leads once** separately if desired. Review the settings before saving.

The rotation moves through eligible user IDs within each matching language and campaign group. Only committed new assignments advance it. API retries, existing clients and duplicate reviews leave rotation unchanged. Manager-entered leads can use automatic routing or an explicit advisor. Employees retain their manual leads. See LEAD-INTAKE.md for request fields, integration authentication and duplicate review.

## Response queue

The dashboard and **Response queue** refresh every minute while visible. Advisors see their own queue. Managers see the whole team. Search by client or advisor and filter by response status. Open a client to log a call, sent WhatsApp or sent email. This closes all pending response timers for that client. Marking read, adding notes, scheduling a task and logging an inbound message leave the clock running. The queue measures recorded outbound attempts. It cannot verify that a customer answered.

| Default elapsed time | Action |
| --- | --- |
| 0 minutes | Enquiry appears under the assigned advisor |
| 5 minutes | Reminder on the dashboard and queue |
| 15 minutes | Overdue warning |
| 30 minutes | Escalated in the manager queue and recorded in the timeline by WP-Cron |
| 60 minutes | Optional one-time transfer of an untouched, automatically routed new lead |

Thresholds are cumulative and apply to new enquiries. A conflicting enquiry begins tracking when a manager links it. Alerts stay inside Portal. No customer messages, emails or WhatsApp notifications are sent.

Transfers require an unanswered lead still in New lead with the original owner. A stage or advisor change, repeat enquiry or manager review cancels pending automatic transfer. If no replacement is available, the lead stays assigned and a retry is scheduled for five minutes later. Transfers use the current roster and opening hours. Disabling automatic reassignment pauses pending transfers. Re-enabling may resume already overdue transfers. The original deadline remains visible after reassignment.

## Deployment and staging

The plugin adds one site-prefixed InnoDB table, pera_desk_responses, and schedules pera_response_tick every minute. Include the table in backups and retention procedures. The scheduler handles up to 30 due records per run. Low-traffic WordPress installations may run scheduled jobs late. Verify a server cron runner on staging if timely escalation and transfer are important. Deactivation removes the scheduled hook.

Run the PHP CLI fixtures and Playwright office and desk tests before rollout. On staging, verify simultaneous intake with separate application-password requests, conflicting edits, the current employee roster, role isolation, site timezone, cron execution and a contact logged at the transfer threshold. Use synthetic leads. Confirm the original client record, shortlist and quote history remain attached after a transfer.
