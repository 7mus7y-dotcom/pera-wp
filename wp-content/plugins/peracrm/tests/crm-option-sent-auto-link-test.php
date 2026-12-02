<?php
/**
 * Exercise note saves and property metadata with WordPress storage and URL resolution stubbed.
 */

define('ABSPATH', __DIR__);

$wpdb = new class {
    public function prepare($query, ...$args) { return $query; }
    public function get_var($query) { return null; }
};
$meta = [];
$resolved_urls = [];

function peracrm_table($name) { return $name; }
function peracrm_now_mysql() { return '2026-01-01 12:00:00'; }
function sanitize_key($value) { return $value; }
function sanitize_textarea_field($value) { return $value; }
function absint($value) { return abs((int) $value); }
function wp_parse_url($url) { return parse_url($url); }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? null; }
function update_post_meta($id, $key, $value) { $GLOBALS['meta'][$id][$key] = $value; return true; }
function get_post_type($id) {
    return [11 => 'property', 12 => 'bodrum-property', 13 => 'property', 14 => 'page', 15 => 'property'][$id] ?? null;
}
function get_post_status($id) { return $id === 13 ? 'draft' : 'publish'; }
function url_to_postid($url) {
    $GLOBALS['resolved_urls'][] = $url;
    return [
        'https://www.peraproperty.com/property/istanbul/?utm_source=note#details' => 11,
        'https://peraproperty.com/bodrum-property/coast/' => 12,
        'https://peraproperty.com/property/draft/' => 13,
        'https://peraproperty.com/about/' => 14,
    ][$url] ?? 0;
}

require dirname(__DIR__) . '/inc/repositories/notes.php';

function expect_same($expected, $actual, $message) {
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL $message\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

$body = "Listings:\n(https://www.peraproperty.com/property/istanbul/?utm_source=note#details).\n"
    . "https://peraproperty.com/bodrum-property/coast/, https://peraproperty.com/bodrum-property/coast/.\n"
    . "https://peraproperty.com/property/draft/ https://peraproperty.com/about/\n"
    . "https://peraproperty.com/property/missing/ https://other.example/property/istanbul/\n"
    . "https://peraproperty.com.other.example/property/istanbul/";

expect_same(1, peracrm_note_add(1, 2, $body, 'options_sent', [15, '11', 15, 13, 14]), 'mixed note saves');
$note = peracrm_notes_list(1)[0];
expect_same([15, 11, 12], $note['property_ids'], 'valid manual and URL matches merge without duplicates');
expect_same($body, $note['note_body'], 'matching leaves note text intact');
expect_same(false, (bool) array_filter($resolved_urls, function ($url) {
    return strpos($url, 'other.example') !== false;
}), 'external URLs never reach the resolver');

expect_same(1, peracrm_note_add(2, 2, 'https://peraproperty.com/bodrum-property/coast/', 'options_sent'), 'URL-only note saves');
expect_same([12], peracrm_notes_list(2)[0]['property_ids'], 'URL-only note stores property metadata');

expect_same(1, peracrm_note_add(3, 2, 'See https://peraproperty.com/property/missing/', 'options_sent'), 'note without matches or selections saves');
$note = peracrm_notes_list(3)[0];
expect_same('options_sent', $note['activity_type'], 'unlinked note retains its type');
expect_same([], $note['property_ids'], 'unlinked note has no property metadata IDs');

$resolved_urls = [];
expect_same(1, peracrm_note_add(4, 2, $body, 'general', [15]), 'General note saves');
expect_same([], peracrm_notes_list(4)[0]['property_ids'], 'General notes have no linked properties');
expect_same([], $resolved_urls, 'General notes skip URL resolution');

echo "PASS Options sent note saves and URL matching.\n";
