<?php
// CLI only. Dedicated disposable WordPress installation with no active plugins.
use Pera\Property as API;
if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true) || getenv('PPA_DISPOSABLE') !== 'yes') {
    exit(1);
}
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'example.test';
require getenv('WP_FIXTURE') . '/wp-load.php';
if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'example.test') {
    throw new Exception('Unexpected fixture');
}
$root = dirname(__DIR__, 2) . '/wp-content/';
require $root . 'plugins/pera-property-api/pera-property-api.php';
require $root . 'themes/hello-elementor-child/inc/v2-units-index.php';
register_post_type('property', ['public' => true, 'supports' => ['title', 'thumbnail', 'editor', 'excerpt']]);
foreach (API\TAX as $tax) {
    register_taxonomy($tax, 'property', ['hierarchical' => true]);
}
foreach (['special' => 'Project', 'district' => 'Eyup', 'property_type' => 'Residential'] as $tax => $term) {
    if (!term_exists($term, $tax)) {
        wp_insert_term($term, $tax);
    }
}
function acf_get_field($key)
{
    foreach (API\catalog() as $name => [$k, $type]) {
        if ($k === $key) {
            $f = compact('key', 'name', 'type');
            if ($name === 'v2_units') {
                foreach (array_merge(API\UNIT, ['v2_index_key']) as $child) {
                    $f['sub_fields'][] = acf_get_field(API\catalog()[$child][0]);
                };
            }
            return $f;
        }
    }
}
function update_field($key, $value, $id)
{
    $map = API\catalog();
    $name = acf_get_field($key)['name'] ?? $key;
    if ($name === 'v2_units') {
        foreach ($value as $i => $row) {
            foreach ($row as $k => $v) {
                $n = acf_get_field($k)['name'] ?? $k;
                update_post_meta($id, "v2_units_{$i}_$n", $v);
                update_post_meta($id, "_v2_units_{$i}_$n", $map[$n][0]);
            };
        }
        $value = count($value);
    }
    update_post_meta($id, $name, $value);
    update_post_meta($id, '_' . $name, $map[$name][0]);
}
function get_field($name, $id)
{
    $rows = API\record($id)['property']['v2_units'];
    foreach ($rows as $i => &$row) {
        $row['v2_index_key'] = get_post_meta($id, "v2_units_{$i}_v2_index_key", true);
    }
    return $rows;
}
