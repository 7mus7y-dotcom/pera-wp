<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
function number($v, $integer = false)
{
    check(
        (is_int($v) || is_float($v) || is_string($v)) &&
            preg_match($integer ? '/^[1-9]\d{0,11}$/D' : '/^[0-9]{1,10}(?:\.\d{1,4})?$/D', (string) $v) &&
            $v > 0,
        'Expected positive number',
    );
    return (string) ($integer ? (int) $v : (float) $v);
}
function units($rows, $resale)
{
    check(
        is_array($rows) && array_is_list($rows) && count($rows) >= 1 && count($rows) <= ($resale ? 1 : 50),
        'Invalid number of V2 units',
    );
    $seen = [];
    foreach ($rows as &$row) {
        only($row, UNIT);
        check(!in_array(null, $row, true), 'Omit unknown V2 values');
        foreach (UNIT as $key) {
            $v = $row[$key] ?? '';
            $max = str_ends_with($key, '_max');
            if ($max && $v === '') {
                $row[$key] = '';
                continue;
            }
            $row[$key] = number($v, !str_contains($key, 'size'));
            if ($max) {
                check(!$resale && $row[$key] >= $row[str_replace('_max', '_min', $key)], 'Invalid maximum');
            }
        }
        check(!isset($seen[$row['v2_bedrooms']]), 'Duplicate bedroom row');
        $seen[$row['v2_bedrooms']] = true;
        $row = array_replace(array_fill_keys(UNIT, ''), $row);
    }
    return $rows;
}
function offers($old, $patch)
{
    check(is_array($patch) && count($patch) <= 100, 'Expected offer patches');
    foreach ($patch as $i => $row) {
        check(is_int($i) && $i >= 0 && $i <= count($old) && $i < 100, 'Invalid offer index');
        only($row, OFFER);
        foreach ($row as $k => $v) {
            check($v !== null, 'Omit unknown offer values');
            if (in_array($k, ['gross_sqm', 'net_sqm', 'list_price', 'cash_price'], true)) {
                $v = $v === '' ? '' : number($v, str_contains($k, 'price'));
            } elseif ($k === 'show_in_gallery') {
                check(is_bool($v), 'Expected boolean');
            } elseif (str_ends_with($k, '_id')) {
                check(
                    (is_int($v) && $v >= 0) ||
                        ($k === 'floor_plan_id' && is_string($v) && str_starts_with($v, '@')),
                    'Expected media ID',
                );
            } else {
                $v = copy_text($v, false);
            }
            $row[$k] = $v;
        }
        $old[$i] = array_replace($old[$i] ?? [], $row);
    }
    $seen = [];
    foreach ($old as $r) {
        foreach (['net_sqm', 'gross_sqm', 'cash_price', 'list_price'] as $key) {
            if (isset($r[$key]) && $r[$key] !== '') {
                number($r[$key], str_contains($key, 'price'));
            }
        }
        check(
            !empty($r['type']) &&
                strlen($r['type']) <= 8 &&
                (!empty($r['list_price']) || !empty($r['cash_price'])),
            'Offer requires type and USD price',
        );
        check(
            empty($r['net_sqm']) || empty($r['gross_sqm']) || $r['net_sqm'] <= $r['gross_sqm'],
            'Net exceeds gross',
        );
        $key = implode(
            '|',
            array_map(fn($k) => strtolower(trim($r[$k] ?? '')), ['type', 'floor', 'net_sqm', 'gross_sqm']),
        );
        check(!isset($seen[$key]), 'Duplicate offer identity');
        $seen[$key] = true;
    }
    return $old;
}
function verify_index($id, $rows)
{
    $prices = [];
    $beds = [];
    foreach ($rows as $i => $row) {
        $beds[] = $row['v2_bedrooms'];
        $prices[] = $row['v2_price_usd_min'];
        if ($row['v2_price_usd_max']) {
            $prices[] = $row['v2_price_usd_max'];
        }
        foreach (array_merge(UNIT, ['v2_index_key']) as $k) {
            check(
                get_post_meta($id, "_v2_units_{$i}_$k", true) === catalog()[$k][0],
                "Invalid V2 reference $k",
                500,
            );
        }
        $key = get_post_meta($id, "v2_units_{$i}_v2_index_key", true);
        $min = $row['v2_price_usd_min'];
        $max = $row['v2_price_usd_max'] ?: $min;
        $sizes = explode('-', explode('|', $key)[1] ?? '');
        check(
            count($sizes) === 2 &&
                $sizes[0] == $row['v2_gross_size_min'] &&
                $sizes[1] == ($row['v2_gross_size_max'] ?: $row['v2_gross_size_min']) &&
                str_starts_with($key, $row['v2_bedrooms'] . '|') &&
                str_ends_with($key, "|$min-$max"),
            'Invalid unit index. Reindex V2 rows.',
            500,
        );
    }
    check(
        get_post_meta($id, 'v2_index_flat', true) === '|' . implode('|', $beds) . '|' &&
            get_post_meta($id, 'v2_price_usd_min', true) == min($prices) &&
            get_post_meta($id, 'v2_price_usd_max', true) == max($prices),
        'Invalid price bounds',
        500,
    );
}
