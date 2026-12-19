<?php
defined('ABSPATH') || exit;

// Only searchable attributes are returned. Keep the plan media on the floor endpoint.
function pera_portal_search_specs($unit_id, $type)
{
    $specs = [];
    foreach (['bedrooms', 'orientation', 'view', 'balcony', 'terrace'] as $key) {
        $specs[$key] = sanitize_text_field((string) get_post_meta($unit_id, '_pera_' . $key, true));
    }
    if ($specs['bedrooms'] === '' && preg_match('/^(\d+(?:[.,]\d+)?)\s*(?:\+|br\b|bed|$)/i', trim($type), $match)) {
        $specs['bedrooms'] = str_replace(',', '.', $match[1]);
    }
    if ($specs['bedrooms'] === '' && preg_match('/^studio\b/i', trim($type))) {
        $specs['bedrooms'] = '0';
    }
    return $specs;
}

function pera_portal_search_matches(array $row, array $filters)
{
    if ($filters['q'] !== '') {
        $haystack = implode(' ', [$row['unit_code'], $row['unit_type'], $row['view'], $row['orientation']]);
        if (stripos(remove_accents($haystack), remove_accents($filters['q'])) === false) {
            return false;
        }
    }
    if (!in_array($row['status'], explode(',', $filters['statuses']), true)) {
        return false;
    }
    foreach (['currency', 'bedrooms', 'balcony', 'terrace'] as $key) {
        if ($filters[$key] !== '' && $row[$key] !== $filters[$key]) {
            return false;
        }
    }
    foreach (['orientation', 'view'] as $key) {
        if ($filters[$key] !== '' && !in_array($filters[$key], array_map('trim', explode('|', $row[$key])), true)) {
            return false;
        }
    }
    foreach (['price', 'price_per_sqm', 'gross_size', 'net_size', 'floor_number'] as $key) {
        $min = $filters[$key . '_min'];
        $max = $filters[$key . '_max'];
        if ($min === '' && $max === '') {
            continue;
        }
        if (!is_numeric($row[$key]) || ($min !== '' && $row[$key] < $min) || ($max !== '' && $row[$key] > $max)) {
            return false;
        }
    }
    return true;
}

function pera_portal_rest_search_units(WP_REST_Request $request)
{
    $keys = ['q', 'currency', 'bedrooms', 'orientation', 'view', 'balcony', 'terrace', 'statuses'];
    foreach (['price', 'price_per_sqm', 'gross_size', 'net_size', 'floor_number'] as $field) {
        $keys[] = $field . '_min';
        $keys[] = $field . '_max';
    }
    $filters = [];
    foreach ($keys as $key) {
        $value = $request->get_param($key) ?? ($key === 'statuses' ? 'available,reserved,sold' : '');
        if (!is_scalar($value) || strlen((string) $value) > 512 ||
            (preg_match('/_(min|max)$/', $key) && $value !== '' && !is_numeric($value))) {
            return new WP_Error('invalid_search', 'Invalid search filter.', ['status' => 400]);
        }
        $filters[$key] = sanitize_text_field((string) $value);
    }
    $mode = pera_portal_rest_sanitize_mode($request->get_param('mode'));
    if ($mode === 'internal' && (!function_exists('pera_portal_current_user_can_access') || !pera_portal_current_user_can_access())) {
        $mode = 'external';
    }
    $building = absint($request->get_param('building_id'));
    $floors = get_posts([
        'post_type' => 'pera_floor', 'post_status' => 'publish', 'numberposts' => -1,
        'meta_key' => 'building', 'meta_value' => (string) $building, 'suppress_filters' => false,
    ]);
    $numbers = [];
    foreach ($floors as $floor) {
        $numbers[$floor->ID] = sanitize_text_field((string) get_post_meta($floor->ID, 'floor_number', true));
    }
    $posts = $numbers ? get_posts([
        'post_type' => 'pera_unit', 'post_status' => pera_portal_rest_post_statuses_for_mode($mode),
        'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => false,
        'meta_query' => [['key' => 'floor', 'value' => array_keys($numbers), 'compare' => 'IN']],
    ]) : [];
    $options = ['orientation' => [], 'view' => [], 'currency' => [], 'bedrooms' => []];
    $matches = [];
    $layout = [];
    foreach ($posts as $post) {
        $floor_id = (int) get_post_meta($post->ID, 'floor', true);
        if (!isset($numbers[$floor_id])) {
            continue;
        }
        $row = pera_portal_unit_summary($post->ID);
        if ($row['unit_code'] === '') {
            continue;
        }
        $row += pera_portal_search_specs($post->ID, $row['unit_type']);
        $row['floor_id'] = $floor_id;
        $row['floor_number'] = $numbers[$floor_id];
        $row['currency'] = strtoupper($row['currency']);
        foreach ($options as $key => $values) {
            foreach (explode('|', $row[$key]) as $part) {
                $value = trim($part);
                if ($value !== '' && !in_array($value, $options[$key], true)) {
                    $options[$key][] = $value;
                }
            }
        }
        $row['slot'] = $layout[$floor_id] ?? 0;
        $layout[$floor_id] = $row['slot'] + 1;
        if (pera_portal_search_matches($row, $filters)) {
            $matches[] = $row;
        }
    }
    $response = rest_ensure_response(compact('matches', 'options', 'layout'));
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}
