<?php
defined('ABSPATH') || exit;

// Prices in minor units and rates in basis points. Avoid binary rounding in the calculations.
function pera_portal_hundredths($value)
{
    if (!is_scalar($value) || is_bool($value)) {
        return null;
    }
    $value = str_replace(',', '.', trim((string) $value));
    if (!preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', $value, $parts)) {
        return null;
    }
    return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
}

function pera_portal_payment_error($message, $status = 400)
{
    return new WP_Error('pera_payment_terms', $message, ['status' => $status]);
}

function pera_portal_validate_plans(array $rows)
{
    $plans = [];
    foreach ($rows as $row) {
        if (empty($row['active'])) {
            continue;
        }
        $label = is_string($row['label'] ?? null) ? sanitize_text_field($row['label']) : '';
        $discount = pera_portal_hundredths($row['discount'] ?? null);
        $deposit = pera_portal_hundredths($row['deposit'] ?? null);
        $months = $row['months'] ?? '';
        if (!$label || in_array(strtolower($label), array_map('strtolower', array_column($plans, 'label')), true)) {
            return pera_portal_payment_error('Give each enabled plan a unique name.');
        }
        if ($discount === null || $discount >= 10000 || $deposit === null || $deposit > 10000) {
            return pera_portal_payment_error('Use a discount below 100% and a deposit from 0 to 100%, with up to two decimal places.');
        }
        if (!is_scalar($months) || !preg_match('/^[0-9]{1,3}$/D', (string) $months) || (int) $months > 360 ||
            (((int) $months === 0) !== ($deposit === 10000))) {
            return pera_portal_payment_error('Use zero months for 100% upfront. Otherwise enter 1 to 360 monthly payments.');
        }
        $plans[] = ['label' => $label, 'discount_bp' => $discount, 'deposit_bp' => $deposit, 'months' => (int) $months];
    }
    return $plans;
}

function pera_portal_calculate_plan($list, $currency, $terms)
{
    $discount = intdiv($list * $terms['discount_bp'] + 5000, 10000);
    $total = $list - $discount;
    $deposit = intdiv($total * $terms['deposit_bp'] + 5000, 10000);
    $balance = $total - $deposit;
    $months = $terms['months'];
    if ($total < 1 || ($months && $balance < $months)) {
        return null;
    }
    // Allocate one extra minor unit to each of the first remainder months.
    $regular = $months ? intdiv($balance, $months) : 0;
    $extra = $months ? $balance % $months : 0;
    $schedule = [];
    for ($month = 1; $month <= $months; $month++) {
        $schedule[] = $regular + ($month <= $extra ? 1 : 0);
    }
    $plan = $terms + [
        'currency' => $currency, 'list_minor' => $list, 'discount_minor' => $discount,
        'total_minor' => $total, 'deposit_minor' => $deposit, 'balance_minor' => $balance,
        'instalments' => $schedule,
    ];
    $plan['revision'] = hash('sha256', wp_json_encode($plan));
    return $plan;
}

function pera_portal_payment_offers($building_id, $unit_id)
{
    $rules = get_post_meta($building_id, '_pera_payment_rules', true);
    if (!$rules) {
        return [];
    }
    $price = pera_portal_hundredths(get_post_meta($unit_id, 'price', true));
    $currency = strtoupper(trim((string) get_post_meta($unit_id, 'currency', true)));
    if (!$price || !in_array($currency, ['USD','EUR','TRY','GBP'], true) || PHP_INT_SIZE < 8) {
        return pera_portal_payment_error('Check the unit list price and currency before quoting.');
    }
    $offers = [];
    foreach ($rules as $terms) {
        $offer = pera_portal_calculate_plan($price, $currency, $terms);
        if ($offer) {
            $offers[] = $offer;
        }
    }
    return $offers ?: pera_portal_payment_error('The list price cannot support these instalments.');
}

function pera_portal_resolve_payment($building_id, $unit_id, array $request)
{
    $offers = pera_portal_payment_offers($building_id, $unit_id);
    if (is_wp_error($offers)) {
        return $offers;
    }
    $revision = $request['payment_revision'] ?? '';
    if (!$offers && $revision === '') {
        return null; // Preserve manual quoting on buildings with no active rules.
    }
    foreach ($offers as $offer) {
        if ($offer['revision'] === $revision &&
            $offer['currency'] === ($request['currency'] ?? '') &&
            $offer['total_minor'] === pera_portal_hundredths($request['quoted_price'] ?? null)) {
            return $offer;
        }
    }
    return pera_portal_payment_error('The price or payment terms changed. Reload the options and confirm a current plan.', 409);
}
