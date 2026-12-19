<?php
// CLI fixtures for the payment engine, snapshot, post-meta round trip and client quote.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
class WP_Error {
    public function __construct(public $code, public $message, public $data = []) {}
}
class WP_Post {
    public function __construct(public $ID, public $post_type) {}
}
class WP_Query {
    public $posts;
    public function __construct($args) { $this->posts = [$args['post_type'] === 'pera_quote' ? 4 : 1]; }
}
function check($ok) { if (!$ok) throw new Exception('Check failed on line ' . debug_backtrace()[0]['line']); }
function __( $s ) { return $s; }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_key($s) { return strtolower($s); }
function sanitize_textarea_field($s) { return $s; }
function sanitize_email($s) { return $s; }
function absint($n) { return abs((int) $n); }
function is_wp_error($o) { return $o instanceof WP_Error; }
function wp_json_encode($o) { return json_encode($o); }
function wp_slash($s) { return addslashes($s); }
function get_post_meta($id,$key,$single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id,$key,$v) { $GLOBALS['meta'][$id][$key] = is_string($v) ? stripslashes($v) : $v; }
function wp_insert_post($args) { return 4; }
function get_post($id) { return new WP_Post($id, [1=>'pera_unit',2=>'pera_floor',3=>'pera_building',4=>'pera_quote'][$id]); }
function get_attached_file($id) { return __DIR__ . '/../includes/bootstrap.php'; }
function pera_portal_quote_sanitize_svg_markup($s) { return '<svg></svg>'; }
function pera_portal_quote_copy_attachment($id,$type) { return 0; }
function get_gmt_from_date($d) { return $d; }
function get_the_title($id) { return 'Sample'; }
function wp_strip_all_tags($s) { return strip_tags($s); }
function wp_get_current_user() { return (object)['display_name'=>'Test']; }
function get_query_var($s) { return 'sample'; }
function get_bloginfo($s) { return 'Portal'; }
function bloginfo($s) {}
function language_attributes() {}
function body_class() {}
function wp_head() {}
function wp_footer() {}
function status_header($n) {}
function nocache_headers() {}
function esc_html($s) { return htmlspecialchars((string) $s); }
function esc_html__($s) { return esc_html($s); }
function esc_html_e($s) { echo esc_html($s); }
function esc_attr($s) { return esc_html($s); }
function esc_attr__($s) { return esc_html($s); }
require __DIR__ . '/../includes/payments.php';
require __DIR__ . '/../includes/quotes/snapshot-service.php';
require __DIR__ . '/../includes/quotes/repository.php';
function client_quote() {
    ob_start();
    include __DIR__ . '/../templates/portal-quote.php';
    return ob_get_clean();
}

$meta = [1=>['floor'=>2,'unit_code'=>'A10','price'=>'2000000.00','currency'=>'USD'],2=>['building'=>3,'floor_svg'=>5]];
$request = ['quoted_price'=>1900000,'currency'=>'USD','expires_at'=>gmdate('Y-m-d H:i:s',time()+86400)];
check(pera_portal_quote_build_snapshot(1,$request)['snapshot']['payment_plan'] === null);
$cash = ['active'=>1,'label'=>'Cash','discount'=>'10','deposit'=>'100','months'=>'0'];
$monthly = ['active'=>1,'label'=>'12 months','discount'=>'5','deposit'=>'50','months'=>'12'];
$long = ['active'=>1,'label'=>'24 months','discount'=>'0','deposit'=>'40','months'=>'24'];
foreach (['discount'=>'100','deposit'=>'101','label'=>'','months'=>'361'] as $key=>$bad) {
    check(is_wp_error(pera_portal_validate_plans([[$key=>$bad]+$monthly])));
}
check(is_wp_error(pera_portal_validate_plans([$cash,$cash])));
check(is_wp_error(pera_portal_validate_plans([['months'=>0]+$monthly])));
check(is_wp_error(pera_portal_validate_plans([['months'=>1]+$cash])));
check(pera_portal_hundredths('3,45')===345 && pera_portal_hundredths('1.234')===null);
$meta[3]['_pera_payment_rules'] = pera_portal_validate_plans([$cash,$monthly,$long]);
$offers = pera_portal_payment_offers(3,1);
check($offers[0]['deposit_minor']===180000000 && !$offers[0]['instalments']);
check($offers[1]['deposit_minor']===95000000 && $offers[1]['instalments'][0]===7916667);
check($offers[2]['instalments']===array_fill(0,24,5000000));
foreach ([1,2,3,7,12,24,36,120,360] as $n) {
    foreach ([1000001,124543890,99999999999999] as $price) {
        $offer = pera_portal_calculate_plan($price,'EUR',['discount_bp'=>321,'deposit_bp'=>3333,'months'=>$n]);
        check($offer['discount_minor']+$offer['deposit_minor']+array_sum($offer['instalments'])===$price);
        check(max($offer['instalments'])-min($offer['instalments'])<=1);
    }
}
check(is_wp_error(pera_portal_quote_build_snapshot(1,$request)));
$request['payment_revision']=$offers[1]['revision'];
foreach (['quoted_price'=>1,'currency'=>'TRY','payment_revision'=>'bad'] as $key=>$value) {
    check(pera_portal_quote_build_snapshot(1,[$key=>$value]+$request)->data['status']===409);
}
$payload = pera_portal_quote_build_snapshot(1,$request)['snapshot'];
$payload['consultant_note']="Çınar\nApproved \"offer\"";
pera_portal_quote_save(['reference'=>'Test','payload'=>$payload]);
check(json_decode($meta[4]['_pera_quote_payload_v1'],true)['consultant_note']===$payload['consultant_note']);
$meta[1]['price']='2100000';
check(pera_portal_quote_build_snapshot(1,$request)->data['status']===409);
$meta[3]['_pera_payment_rules']=[];
check(is_wp_error(pera_portal_quote_build_snapshot(1,$request)));
$html=client_quote();
check(str_contains($html,'1,900,000.00 USD') && str_contains($html,'950,000.00 USD'));
check(substr_count($html,'79,166.67 USD')===8 && substr_count($html,'79,166.66 USD')===4);
unset($payload['payment_plan']);
$meta[4]['_pera_quote_payload_v1']=json_encode($payload);
check(!str_contains(client_quote(), 'Monthly instalments'));
echo "Payment and frozen quote tests passed\n";
