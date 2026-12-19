<?php
defined('ABSPATH') || exit;

// Only resolve selections through the same unit, floor and building boundaries as the viewer.
function pera_portal_comparison_unit($id, $mode)
{
    $unit = get_post($id);
    if (!$unit || $unit->post_type !== 'pera_unit' ||
        !in_array($unit->post_status, pera_portal_rest_post_statuses_for_mode($mode), true)) {
        return null;
    }
    $floor_id = absint(get_post_meta($id, 'floor', true));
    $floor = $floor_id ? get_post($floor_id) : null;
    if (!$floor || $floor->post_type !== 'pera_floor' || $floor->post_status !== 'publish') {
        return null;
    }
    $building_id = absint(get_post_meta($floor_id, 'building', true));
    $building = $building_id ? get_post($building_id) : null;
    if (!$building || $building->post_type !== 'pera_building' || $building->post_status !== 'publish') {
        return null;
    }
    $offers = pera_portal_payment_offers($building_id, $id);
    return pera_portal_unit_with_plan($id, true) + [
        'payment_plans' => is_wp_error($offers) ? [] : $offers,
        'payment_error' => is_wp_error($offers) ? $offers->get_error_message() : '',
        'payment_options' => sanitize_text_field((string) get_post_meta($id, '_pera_payment_options', true)),
        'building_id' => $building_id,
        'building_title' => wp_strip_all_tags(get_the_title($building_id)),
        'floor_id' => $floor_id,
        'floor_number' => sanitize_text_field((string) get_post_meta($floor_id, 'floor_number', true)),
        'floor_title' => wp_strip_all_tags(get_the_title($floor_id)),
    ];
}

function pera_portal_rest_compare_units(WP_REST_Request $request)
{
    $mode = pera_portal_rest_sanitize_mode($request->get_param('mode'));
    $ids = array_unique(explode(',', $request->get_param('ids')));
    $rows = [];
    foreach ($ids as $id) {
        $row = pera_portal_comparison_unit((int) $id, $mode);
        if ($row) {
            $rows[] = $row;
        }
    }
    $response = rest_ensure_response($rows);
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}
