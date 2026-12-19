# Portal payment plans

## Setup

Open **Buildings → Edit → Portal payment plans**. A user needs permission to edit that building and either manage_options or pera_portal_manage_payment_plans. No capabilities are granted automatically.

The initial cash, 12-month and 24-month rows are disabled examples. Enter approved names, discounts, upfront percentages and terms. Enable the rows to offer, then update the building. A blank row is available after each save. Unchecked rows are discarded. Validation errors leave the previous payment rules in place.

Rules apply to all units in this building. Configure each block separately for a development with multiple buildings. Once enabled, these plans replace manual quote pricing and the comparison's free-text payment options. Disable all rows to return to manual pricing. No existing unit or quote data needs migration.

## Sales workflow

Select an apartment and review the available plans in Create Client Quote. Expand the monthly schedule to inspect individual amounts. Choose a plan, enter the expiry and customer details and create the quote. The comparison also shows available plans, grouped under each apartment. A comparison reads current inventory. The issued quote holds one frozen plan.

The server recalculates the selected terms from the current list price and building rules. If the selected terms, price or currency no longer match, the quote is rejected and the viewer reloads the options for confirmation.

## Calculation

- Use the recorded unit currency (USD, TRY, EUR or GBP). Enter prices with at most two decimal places and no thousands separators.
- Discounts and deposits allow up to two percentage decimal places. Discount is applied to list price, then the deposit is applied to the discounted total. Both round half up to the nearest minor currency unit.
- Cash is 100% upfront with zero monthly payments. Other plans use 1–360 monthly payments, starting one month after the upfront payment. Months are relative, with no assumed contract date.
- The earliest payments receive one extra minor unit each until the remainder is exhausted. No interest, exchange rate conversion, fees or taxes are added.
- The quote stores the plan name, percentages, list and final prices, discount, upfront amount, balance, currency and exact monthly amounts. Earlier quotes without a schedule continue to render.

## Verification

Run php tests/payment-plans.php and php tests/unit-search.php. Run python assets/src/explorer/smoke.py with Playwright Chromium installed. Browser fixtures simulate stale terms and failed requests intentionally. On staging verify an authorised building edit, a plan quote and a manual quote, then confirm the public quote still shows the original schedule after changing the price.
