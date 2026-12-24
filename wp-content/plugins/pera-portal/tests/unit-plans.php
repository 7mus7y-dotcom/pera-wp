<?php
// CLI contract tests for the inventory REST serializer and native media resolver.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
function absint($n) { return abs((int) $n); }
function sanitize_key($s) { return strtolower($s); }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function wp_strip_all_tags($s) { return strip_tags($s); }
function sanitize_file_name($s) { return $s; }
function sanitize_mime_type($s) { return $s; }
function esc_url_raw($s, $protocols = null) { return $s; }
function get_the_title($id) { return "Unit $id"; }
function get_post_type($id) { return $GLOBALS['media'][$id]['type'] ?? null; }
function get_post_status($id) { return $GLOBALS['media'][$id]['status'] ?? 'inherit'; }
function get_post_mime_type($id) { return $GLOBALS['media'][$id]['mime'] ?? false; }
function wp_get_attachment_url($id) { return $GLOBALS['media'][$id]['url'] ?? false; }
function get_attached_file($id) { return $GLOBALS['media'][$id]['file'] ?? false; }
function attachment_url_to_postid($url) {
    foreach ($GLOBALS['media'] as $id => $row) {
        if (($row['url'] ?? '') === $url) return $id;
    }
    return 0;
}
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function check($ok) { if (!$ok) throw new Exception('Plan assertion failed at ' . debug_backtrace()[0]['line']); }
class WP_REST_Request {
    function get_param($key) { return ['floor_id'=>3, 'mode'=>'external'][$key] ?? null; }
}
class WP_Query {
    public $posts;
    function __construct($args) {
        check($args['meta_query'][0]['value'] === '3');
        $this->posts = [(object)['ID'=>1], (object)['ID'=>2]];
    }
}
function rest_ensure_response($data) {
    return new class($data) {
        function __construct(public $data) {}
        function header($name, $value) { check($name === 'Cache-Control' && $value === 'private, no-store'); }
    };
}
require __DIR__.'/../includes/rest/routes.php';

$media = [
    101=>['type'=>'attachment','mime'=>'image/jpeg','url'=>'https://portal.test/ARZU-004.jpg','file'=>'/uploads/ARZU-004.jpg'],
    102=>['type'=>'attachment','mime'=>'image/png','url'=>'https://portal.test/replacement.png','file'=>'/uploads/replacement.png'],
    103=>['type'=>'attachment','mime'=>'application/pdf','url'=>'https://portal.test/layout.pdf','file'=>'/uploads/layout.pdf'],
    104=>['type'=>'attachment','mime'=>'image/jpeg','url'=>'https://portal.test/deleted.jpg','status'=>'trash'],
    105=>['type'=>'post','mime'=>'image/jpeg','url'=>'https://portal.test/not-media.jpg'],
    106=>['type'=>'attachment','mime'=>'image/jpeg','url'=>false],
    107=>['type'=>'attachment','mime'=>'text/html','url'=>'https://portal.test/invalid.html'],
    108=>['type'=>'attachment','mime'=>'image/webp','url'=>'https://portal.test/legacy.webp'],
];
$meta = [1=>['unit_code'=>'ARZU-004','unit_detail_plan'=>'101'],2=>['unit_code'=>'EMPTY']];
function payload() { return pera_portal_rest_get_units(new WP_REST_Request())->data; }
function assert_plan($id, $mime, $filename) {
    $plan = pera_portal_resolve_unit_plan(1);
    check($plan['has_plan'] && $plan['attachment_id'] === $id);
    check($plan['url'] === $GLOBALS['media'][$id]['url']);
    check($plan['filename'] === $filename && $plan['mime_type'] === $mime);
    $rows = payload();
    check($rows[0]['detail_plan_url'] === $plan['url']);
    check($rows[0]['detail_plan_filename'] === $filename && $rows[0]['detail_plan_mime'] === $mime);
    check($rows[1]['detail_plan_url'] === '');
}
function assert_missing() {
    $plan = pera_portal_resolve_unit_plan(1);
    check(!$plan['has_plan'] && $plan['attachment_id'] === 0);
    $row = payload()[0];
    check($row['detail_plan_url'] === '' && $row['detail_plan_filename'] === '' && $row['detail_plan_mime'] === '');
}

// Native WordPress metadata, without ACF: upload, replace and remove.
check(!function_exists('get_field'));
assert_plan(101, 'image/jpeg', 'ARZU-004.jpg');
$meta[1]['unit_detail_plan'] = 102;
assert_plan(102, 'image/png', 'replacement.png');
$meta[1]['unit_detail_plan'] = '103';
assert_plan(103, 'application/pdf', 'layout.pdf');
$meta[1]['unit_detail_plan'] = '108';
assert_plan(108, 'image/webp', 'legacy.webp');
foreach (['', 0, -101, '101abc', '101.5', 104, 105, 106, 107, 999, ['ID'=>999,'url'=>$media[101]['url']]] as $bad) {
    $meta[1]['unit_detail_plan'] = $bad;
    assert_missing();
}
$meta[1]['unit_detail_plan'] = $media[101]['url'];
assert_plan(101, 'image/jpeg', 'ARZU-004.jpg');

// ACF formatted values remain usable when no raw value is available. A stale
// formatted response must never override a replacement in the native field.
if (!function_exists('get_field')) {
    function get_field($key, $id) {
        if ($key === 'unit_detail_plan') return $GLOBALS['acf'][$id] ?? false;
        return get_post_meta($id, $key, true);
    }
}
unset($meta[1]['unit_detail_plan']);
foreach ([101, '101', ['ID'=>101,'url'=>$media[101]['url']], ['url'=>$media[101]['url']]] as $value) {
    $acf = [1=>$value];
    assert_plan(101, 'image/jpeg', 'ARZU-004.jpg');
}
$meta[1]['unit_detail_plan'] = 102;
assert_plan(102, 'image/png', 'replacement.png');
$meta[1]['unit_detail_plan'] = 999;
assert_missing();
unset($meta[1]['unit_detail_plan'], $acf[1]);
assert_missing();
echo "Apartment plan resolver and inventory REST regression tests passed.\n";
