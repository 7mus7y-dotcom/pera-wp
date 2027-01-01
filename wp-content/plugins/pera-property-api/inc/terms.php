<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
function taxes()
{
    return array_values(array_intersect(TAX, get_object_taxonomies('property')));
}
function norm($text)
{
    return preg_replace(
        '/[^\pL\pN]+/u',
        '',
        strtolower(
            remove_accents(
                strtr(
                    html_entity_decode(
                        wp_strip_all_tags(rawurldecode($text)),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8',
                    ),
                    ['İ' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'ğ' => 'g', 'Ğ' => 'g'],
                ),
                'en_US',
            ),
        ),
    );
}
function terms($tax, $search = '', $page = 1, $size = 0)
{
    check(in_array($tax, taxes(), true), 'Unknown taxonomy');
    $rows = get_terms([
        'taxonomy' => $tax,
        'hide_empty' => false,
        'search' => $search,
        'number' => $size,
        'offset' => ($page - 1) * $size,
        'orderby' => 'term_id',
    ]);
    check(!is_wp_error($rows), 'Cannot read terms', 503);
    return array_map(
        fn($t) => [
            'id' => (int) $t->term_id,
            'slug' => $t->slug,
            'name' => $t->name,
            'parent' => (int) $t->parent,
        ],
        $rows,
    );
}
function resolve($tax, $values)
{
    check(is_array($values) && array_is_list($values) && count($values) <= 100, "Invalid $tax");
    $rows = terms($tax);
    $ids = [];
    foreach ($values as $v) {
        check(is_int($v) || (is_string($v) && strlen($v) <= 200 && norm($v) !== ''), "Invalid $tax selector");
        $n = norm((string) $v);
        $matches = array_filter(
            $rows,
            fn($t) => is_int($v)
                ? $v === $t['id']
                : in_array($n, [norm($t['name']), norm($t['slug'])], true) ||
                    ($tax === 'district' && $n === 'eyupsultan' && $t['slug'] === 'eyup'),
        );
        if (count($matches) !== 1) {
            if (!$matches) {
                usort(
                    $rows,
                    fn($a, $b) => levenshtein($n, norm($a['name'])) <=> levenshtein($n, norm($b['name'])),
                );
            }
            throw new Problem("Resolve $tax by ID", 422, [
                'candidates' => array_values(array_slice($matches ?: $rows, 0, 8)),
            ]);
        }
        $ids[] = reset($matches)['id'];
    }
    check(count(array_unique($ids)) === count($ids), "Duplicate $tax");
    sort($ids);
    return $ids;
}
function geography($data)
{
    foreach (['district', 'property_type'] as $tax) {
        foreach ($data[$tax] as $id) {
            $term = get_term($id, $tax);
            check(
                $term && !is_wp_error($term) && (!$term->parent || in_array($term->parent, $data[$tax])),
                "Include parent for $tax",
            );
        }
    }
    $slugs = array_map(fn($id) => get_term($id, 'special')->slug, $data['special']);
    check(count(array_intersect($slugs, ['project', 'resales'])) === 1, 'Select either Project or Resales');
    return in_array('resales', $slugs, true);
}
