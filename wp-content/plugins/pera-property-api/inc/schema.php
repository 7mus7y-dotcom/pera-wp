<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
const CORE = [
    'title' => 'post_title',
    'slug' => 'post_name',
    'excerpt' => 'post_excerpt',
    'content' => 'post_content',
];
const REQUIRED = [
    'title',
    'slug',
    'project_name',
    'excerpt',
    'about_this_project',
    'v2_units',
    'district',
    'property_type',
    'special',
];
const UNIT = [
    'v2_bedrooms',
    'v2_gross_size_min',
    'v2_gross_size_max',
    'v2_price_usd_min',
    'v2_price_usd_max',
];
const OFFER = [
    'type',
    'floor',
    'net_sqm',
    'gross_sqm',
    'list_price',
    'cash_price',
    'notes',
    'floor_plan_id',
    'video_id',
    'video_text',
    'show_in_gallery',
];
const TAX = ['district', 'property_type', 'special', 'region', 'property_tags'];
function catalog()
{
    static $map;
    return $map ??= json_decode(file_get_contents(ROOT . '/fields.json'), true);
}
function fields()
{
    static $result;
    if (isset($result)) {
        return $result;
    }
    $result = [];
    foreach (catalog() as $name => [$key, $type]) {
        if (in_array($name, array_merge(UNIT, ['v2_index_key']), true)) {
            continue;
        }
        $field = function_exists('acf_get_field') ? acf_get_field($key) : false;
        $live = $field && $field['name'] === $name && $field['type'] === $type;
        if ($live && $name === 'v2_units') {
            $children = array_column($field['sub_fields'] ?? [], 'key', 'name');
            foreach (array_merge(UNIT, ['v2_index_key']) as $child) {
                if (($children[$child] ?? null) !== catalog()[$child][0]) {
                    $live = false;
                }
            }
        }
        $result[$name] = compact('key', 'type', 'live') + [
            'choices' => array_keys($field['choices'] ?? []),
            'readonly' => $name === 'property_developer_profile',
        ];
    }
    return $result;
}
function health()
{
    return [
        'version' => VERSION,
        'property' => post_type_exists('property'),
        'acf' => function_exists('update_field'),
        'indexer' => function_exists('pera_v2_units_reindex_on_save'),
        'private_staging' => !!staging(),
        'capabilities' => capabilities(),
        'taxonomies' => taxes(),
        'missing_fields' => array_keys(array_filter(fields(), fn($f) => !$f['live'])),
    ];
}
function schema()
{
    return health() + [
        'fields' => fields(),
        'core' => array_keys(CORE),
        'featured_image' => 'attachment ID or @reference',
        'required' => REQUIRED,
        'unit_fields' => array_intersect_key(catalog(), array_flip(UNIT)),
        'offer_fields' => OFFER,
        'currencies' => ['USD'],
        'media' => ['types' => MIMES, 'max_bytes' => limit(), 'max_pixels' => PIXELS, 'roles' => ROLES],
        'rules' => [
            'Omit unknown fields. No null. Use [] for empty lists, empty string for optional text.',
            'One V2 row per positive integer bedroom count. Resales require one row and blank maxima.',
            'Include parent terms. Select Project or Resales.',
            'Offers are keyed by zero-based row number. Append at current length.',
            'completion_date uses Ymd. Map requires lat and lng. FAQ uses Question?|Answer with blank lines.',
            'Never include project name or prices in public copy. Review source, claims and images before committing.',
        ],
    ];
}
