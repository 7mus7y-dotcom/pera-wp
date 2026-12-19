<?php
// CLI-only contract test for the search callback, with in-memory WordPress fixtures.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_key($s) { return strtolower($s); }
function remove_accents($s) { return $s; }
function absint($n) { return abs((int) $n); }
function get_the_title($id) { return "Unit $id"; }
function wp_strip_all_tags($s) { return strip_tags($s); }
function pera_portal_current_user_can_access() { return false; }
function rest_ensure_response($data) {
    return new class($data) {
        public $data;
        public function __construct($d) { $this->data = $d; }
        public function header($name, $value) { check($value === 'private, no-store'); }
    };
}
function check($ok) { if (!$ok) throw new Exception('Search assertion failed at ' . debug_backtrace()[0]['line']); }
class WP_Error {}
class WP_REST_Request {
    public $params;
    public function __construct($values) { $this->params = $values; }
    public function get_param($key) { return $this->params[$key] ?? null; }
}
function get_posts($args) {
    check($args['post_status'] === 'publish' || $args['post_status'] === ['publish']);
    if ($args['post_type'] === 'pera_floor') {
        check($args['meta_value'] === '7');
        return [(object)['ID'=>11], (object)['ID'=>12]];
    }
    check($args['meta_query'][0]['value'] === [11,12]);
    return [(object)['ID'=>1], (object)['ID'=>2], (object)['ID'=>3]];
}
function get_post_meta($id, $key, $single) {
    $data = [
        11 => ['floor_number'=>'-1'], 12 => ['floor_number'=>'4'],
        1 => ['floor'=>11,'unit_code'=>'A10','unit_type'=>'Studio','status'=>'sold','currency'=>'TRY'],
        2 => ['floor'=>12,'unit_code'=>'B04','unit_type'=>'3+1','status'=>'available','currency'=>'USD',
              'price'=>'900000','gross_size'=>150,'net_size'=>120,'_pera_orientation'=>'South|West',
              '_pera_view'=>'Sea|Garden','_pera_terrace'=>'yes','_pera_balcony'=>'no'],
        3 => ['floor'=>99,'unit_code'=>'Outside'],
    ];
    return $data[$id][$key] ?? '';
}
require __DIR__ . '/../includes/rest/routes.php';
require __DIR__ . '/../includes/admin/units-manager-page.php';
function search_fixture($params) {
    return pera_portal_rest_search_units(new WP_REST_Request($params + ['mode'=>'internal','building_id'=>7]));
}
$all = search_fixture([])->data;
check(count($all['matches']) === 2);
check($all['options']['bedrooms'] === ['0','3']);
check($all['layout'] === [11=>1,12=>1]);
$filters = ['q'=>'b04','bedrooms'=>'3','price_max'=>'900000','price_min'=>'900000','gross_size_min'=>'150',
    'net_size_max'=>'120','floor_number_min'=>'4','floor_number_max'=>'4','view'=>'Sea','currency'=>'USD',
    'orientation'=>'West','balcony'=>'no','terrace'=>'yes','statuses'=>'available','price_per_sqm_max'=>'6000'];
check(array_column(search_fixture($filters)->data['matches'], 'id') === [2]);
foreach (['price_per_sqm_max'=>'5999','floor_number_max'=>'3','currency'=>'TRY','statuses'=>'','bedrooms'=>'0',
          'net_size_min'=>'121','gross_size_max'=>'149','balcony'=>'yes','view'=>'Park','price_max'=>'0'] as $k=>$v) {
    check(search_fixture([$k=>$v]+$filters)->data['matches'] === []);
}
check(search_fixture(['price_min'=>'bad']) instanceof WP_Error);
check(search_fixture(['view'=>['Sea']]) instanceof WP_Error);
check(search_fixture(['floor_number_max'=>'-1','balcony'=>'no'])->data['matches'] === []);
check(!isset(pera_portal_units_manager_normalize_import_row(['unit_code'=>'A'])['view']));
check(pera_portal_units_manager_normalize_import_row(['bedrooms'=>'3,5','balcony'=>'YES'])['bedrooms']==='3.5');
function wp_unslash($s) { return $s; }
$_REQUEST = ['status'=>'sold','filter_status'=>'all','filter_unit_code'=>'B','unit_code'=>'B04'];
$context = pera_portal_units_manager_get_base_args_from_request();
check($context['status'] === 'all' && $context['unit_code'] === 'B');
echo "Search tests passed\n";
