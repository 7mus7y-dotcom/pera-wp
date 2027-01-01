<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
function target($id, $write = false)
{
    $p = $id > 0 ? get_post($id) : null;
    check(
        $p &&
            $p->post_type === 'property' &&
            in_array($p->post_status, ['draft', 'publish'], true) &&
            $p->post_password === '',
        'Property unavailable',
        404,
    );
    if ($write) {
        allowed('update');
        if ($p->post_status === 'publish') {
            allowed('published');
        }
    }
    return $p;
}
function links($id)
{
    $p = target($id);
    return [
        'property_id' => $id,
        'status' => $p->post_status,
        'edit_url' => admin_url("post.php?post=$id&action=edit"),
        'preview_url' => get_preview_post_link($p),
    ];
}
function digest($value)
{
    return hash('sha256', serialize($value));
}
function record($id)
{
    $p = target($id);
    $d = [];
    foreach (CORE as $k => $prop) {
        $d[$k] = $p->$prop;
    }
    foreach (fields() as $k => $f) {
        $v = get_post_meta($id, $k, true);
        switch ($f['type']) {
            case 'repeater':
                check((int) $v <= 100, 'Unexpected V2 count');
                $rows = [];
                for ($i = 0; $i < (int) $v; $i++) {
                    $row = [];
                    foreach (UNIT as $name) {
                        $row[$name] = get_post_meta($id, "v2_units_{$i}_$name", true);
                    }
                    $rows[] = $row;
                }
                $v = $rows;
                break;
            case 'true_false':
                $v = (bool) $v;
                break;
            case 'file':
            case 'image':
                $v = (int) $v;
                break;
            case 'gallery':
            case 'relationship':
                $v = array_map('intval', $v ?: []);
                break;
            case 'checkbox':
                $v = $v ?: [];
                break;
        }
        $d[$k] = $v;
    }
    foreach (taxes() as $t) {
        $ids = wp_get_object_terms($id, $t, ['fields' => 'ids']);
        check(!is_wp_error($ids), 'Cannot read terms', 503);
        sort($ids);
        $d[$t] = array_map('intval', $ids);
    }
    $d['featured_image'] = (int) get_post_meta($id, '_thumbnail_id', true);
    $d['offers'] = get_post_meta($id, '_pera_latest_offers', true) ?: [];
    $ref = get_post_meta($id, '_ppa_import', true);
    $media = [];
    foreach (media_ids($d) as $aid) {
        if (is_int($aid) && $aid) {
            $media[$aid] = attachment_info($aid);
        }
    }
    return links($id) + [
        'modified_gmt' => $p->post_modified_gmt,
        'import_reference' => $ref,
        'version' => digest([
            $id,
            $p->post_status,
            $p->post_modified_gmt,
            $d,
            $media,
            $ref,
            raw_state($id, array_keys($d)),
        ]),
        'property' => $d,
        'media' => $media,
        'currency' => 'USD',
        'price_range' => [
            get_post_meta($id, 'v2_price_usd_min', true),
            get_post_meta($id, 'v2_price_usd_max', true),
        ],
    ];
}
function search($q)
{
    only($q, [
        'id',
        'reference',
        'status',
        'project_name',
        'title',
        'import_reference',
        'district',
        'page',
        'per_page',
    ]);
    check(!isset($q['id'], $q['reference']) || $q['id'] === $q['reference'], 'Conflicting property IDs');
    $args = [
        'post_type' => 'property',
        'post_status' => ['draft', 'publish'],
        'has_password' => false,
        'posts_per_page' => page_number($q, 'per_page', 20, 100),
        'paged' => page_number($q, 'page', 1, 10000),
        'orderby' => 'ID',
        'order' => 'DESC',
        'ignore_sticky_posts' => true,
    ];
    if (isset($q['status'])) {
        check(in_array($q['status'], $args['post_status'], true), 'Invalid status');
        $args['post_status'] = $q['status'];
    }
    foreach (['id', 'reference'] as $k) {
        if (isset($q[$k])) {
            $args['p'] = page_number($q, $k, 1, PHP_INT_MAX);
        }
    }
    if (isset($q['title'])) {
        $args['title'] = $q['title'];
    }
    if (isset($q['district'])) {
        $args['tax_query'] = [
            [
                'taxonomy' => 'district',
                'terms' => resolve('district', [
                    ctype_digit($q['district']) ? (int) $q['district'] : $q['district'],
                ]),
            ],
        ];
    }
    foreach (['project_name' => 'project_name', 'import_reference' => '_ppa_import'] as $k => $meta) {
        if (isset($q[$k])) {
            $args['meta_query'][] = [
                'key' => $meta,
                'value' => $q[$k],
                'compare' => $k === 'project_name' ? 'LIKE' : '=',
            ];
        }
    }
    $query = new \WP_Query($args);
    $items = [];
    foreach ($query->posts as $p) {
        target($p->ID);
        $items[] = [
            'id' => $p->ID,
            'title' => $p->post_title,
            'slug' => $p->post_name,
            'project_name' => get_post_meta($p->ID, 'project_name', true),
            'status' => $p->post_status,
            'import_reference' => get_post_meta($p->ID, '_ppa_import', true),
        ];
    }
    return ['items' => $items, 'total' => $query->found_posts];
}
function page_number($q, $k, $default, $max)
{
    $v = $q[$k] ?? (string) $default;
    check(ctype_digit($v) && $v > 0 && $v <= $max, 'Invalid ' . $k);
    return (int) $v;
}
function unique_property($data, $id, $ref)
{
    global $wpdb;
    $rows = $wpdb->get_results(
        "SELECT p.ID,p.post_title,p.post_name,m.meta_key,m.meta_value FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON p.ID=m.post_id AND m.meta_key IN ('project_name','_ppa_import') WHERE p.post_type='property' AND p.post_status NOT IN ('trash','auto-draft')",
    );
    check(is_array($rows) && !$wpdb->last_error, 'Duplicate check unavailable', 503);
    foreach ($rows as $r) {
        if ($r->ID != $id) {
            $duplicate =
                $r->post_name === $data['slug'] ||
                norm($r->post_title) === norm($data['title']) ||
                ($r->meta_key === 'project_name' && norm($r->meta_value) === norm($data['project_name'])) ||
                ($ref && $r->meta_key === '_ppa_import' && $r->meta_value === $ref);
            check(!$duplicate, 'Possible duplicate property', 409);
        }
    }
}
