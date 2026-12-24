<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
define('PERA_PORTAL_REST_NAMESPACE','api');
function check($ok) { if (!$ok) throw new Exception('Failure on line '.debug_backtrace()[0]['line']); }
function add_action($key,$cb) { $GLOBALS['hooks'][$key][]=$cb; }
function add_filter(...$args) {}
function apply_filters($hook, $value, ...$args) {
    if ($hook==='pera_portal_staff_building' && isset($GLOBALS['allowed_buildings'])) {
        return $value && in_array($args[0], $GLOBALS['allowed_buildings'], true);
    }
    return $value;
}
function register_rest_route($ns,$path,$args) { $GLOBALS['routes'][$path]=$args; }
function current_user_can($cap) { return in_array($cap,$GLOBALS['caps'],true); }
function user_can($user,$cap) { return in_array('administrator',$user->roles,true); }
function get_current_user_id() { return 7; }
function pera_portal_current_user_can_access() { return current_user_can('access_pera_portal'); }
function pera_routing_manage(){return pera_desk_manager();}
function pera_desk_manager() { return current_user_can('pera_portal_manage_clients') || current_user_can('manage_options'); }
function pera_desk_error($message,$code=400) { return $code; }
function pera_desk_response($data) { return $data; }
function absint($id) {return abs((int)$id);}
function get_post_type($id) {return 'pera_unit';}
function get_post_meta($id,$key,$single) {return $key==='_pera_development' ? ([12=>7,14=>7,15=>8][$id]??0) : ($GLOBALS['fields'][$key]??'');}
function update_post_meta($id,$key,$value) { $GLOBALS['fields'][$key]=$value; return true; }
function pera_inventory_log(...$args) {$GLOBALS['audit'][]=$args;}
function wp_cache_delete(...$args) {}
function pera_portal_booking_live() {return $GLOBALS['live'];}
function pera_portal_units_manager_get_allowed_currencies() {return ['USD'];}
class OfficeDB {
    public $posts='posts';
    function query($sql) {return true;}
    function prepare($sql,$id) {return $sql;}
    function get_var($sql) {return 1;}
}
class OfficeRequest {
    function __construct(public $data) {}
    function get_json_params() {return $this->data;}
}
require __DIR__.'/../includes/accounts.php';
require __DIR__.'/../includes/payments.php';
require __DIR__.'/../includes/suite/core.php';
require __DIR__.'/../includes/office.php';
require __DIR__.'/../includes/office-api.php';
require __DIR__.'/../includes/inventory/api.php';
foreach ($hooks['rest_api_init'] as $cb) $cb();
foreach (pera_portal_team_roles() as $slug=>[$name,$caps]) {
    $admin = $slug==='pera_portal_admin';
    check(isset(pera_office_pages()['manage'])===$admin);
    check(isset(pera_office_pages()['plans'])===$admin);
    check(!isset(pera_office_pages()['staff']));
    foreach ($routes as $path=>$route) check($route['permission_callback']()===($admin && $path!=='/office/staff'));
}
$caps=['access_pera_portal','manage_options','list_users','promote_users','create_users','edit_user','promote_user','edit_post'];
check(pera_office_staff_access());
$user=(object)['ID'=>8,'roles'=>['pera_portal_employee']];
check(pera_office_editable_user($user));
$user->roles[]='editor';
check(!pera_office_editable_user($user));
$user->roles=['pera_portal_admin'];
$user->ID=7;
check(!pera_office_editable_user($user));
$wpdb=new OfficeDB();
$fields=['price'=>'100','currency'=>'USD','status'=>'available'];
$request=new OfficeRequest(['id'=>1,'previous'=>$fields,'price'=>'110','currency'=>'USD','status'=>'sold']);
$live=[1=>['event'=>'held']];
check(pera_office_api_stock($request)===409 && $fields['price']==='100');
$live=null;
check(pera_office_api_stock($request)===409);
$live=[];
check(pera_office_api_stock($request)===['id'=>1] && $fields['price']==='110');
check(pera_office_api_stock($request)===409);
check(count($audit)===1 && $audit[0][2]['price']==='100' && $audit[0][3]['price']==='110');
if (empty($argv[1])) {echo "Office access, holds and outdated edits passed.\n";exit;}

require __DIR__.'/../includes/suite/pipeline.php';
function add_shortcode(...$args){}
function pera_portal_booking_manager(){return true;}
foreach (['setup','visits','channels','contracts','performance','presentation'] as $module) require __DIR__.'/../includes/suite/'.$module.'.php';
// Check the catalog consumed by both development navigation and the viewer.
$allowed_buildings = [14, 16];
$restricted = pera_office_catalog();
check(array_column($restricted['buildings'], 'id') === [14, 16]);
check(array_column($restricted['buildings'], 'development_id') === [7, 0]);
check(array_column($restricted['developments'], 'id') === [7, 0]);
$allowed_buildings = [];
check(pera_office_catalog() === ['developments'=>[], 'buildings'=>[]]);
unset($allowed_buildings);
check(array_column(pera_office_catalog()['developments'], 'id') === [7, 8, 9, 0]);
// Render the real template for the browser fixture.
function get_option($key,$fallback) {return $fallback;}
function is_user_logged_in() {return $GLOBALS['argv'][1]!=='login';}
function wp_get_current_user() {return (object)['display_name'=>'Deniz','roles'=>['administrator']];}
function get_posts($args) {return array_map(static fn($id)=>(object)['ID'=>$id],$args['post_type']==='pera_development'?[7,8,9]:[12,14,15,16]);}
function get_the_title($post) {return [7=>'Park',8=>'Etiler',9=>'Empty project',12=>'Garden residences',14=>'Marina tower',15=>'Garden residences',16=>'Legacy block'][$post->ID];}
function wp_strip_all_tags($text) {return strip_tags($text);}
function home_url($path) {return 'https://portal.test'.$path;}
function rest_url($path) {return home_url('/'.$path);}
function admin_url($path) {return home_url('/wp-admin/'.$path);}
function add_query_arg($key,$value,$url) {return $url.'?'.$key.'='.$value;}
function wp_login_form($args) {echo '<form><p><label>Email<input type="text"></label></p><p><label>Password<input type="password"></label></p><p><label><input type="checkbox"> Remember me</label></p><p><input type="submit" value="Sign in"></p></form>';}
function wp_lostpassword_url($url) {return '/reset';}
function wp_logout_url($url) {return '/logout';}
function wp_create_nonce($key) {return 'fixture';}
function show_admin_bar($show) {}
function nocache_headers() {}
function status_header($code) {}
function pera_portal_get_dist_asset_url($path) {return '/'.$path;}
function pera_portal_get_asset_version($file) {return 1;}
function plugin_dir_url($file) {return '/ui/';}
function trailingslashit($path) {return rtrim($path,'/').'/';}
function wp_register_style($name,$path,$deps=[]) {$GLOBALS['styles'][$name]=[$path,$deps];}
function wp_enqueue_style($name,$path=null,$deps=[]) {
    if ($path!==null) wp_register_style($name,$path,$deps);
    [$url,$dependencies]=$GLOBALS['styles'][$name];
    foreach ($dependencies as $dep) wp_enqueue_style($dep);
    if ($url) $GLOBALS['css'][$name]=$url;
}
if (($argv[2]??'')==='shared') require dirname(__DIR__,2).'/pera-ui/pera-ui.php';
function wp_enqueue_script($name,$path) {$GLOBALS['js'][]=$path;}
function pera_portal_phone_assets() {
    wp_enqueue_style('phone','/phone.css');
    wp_enqueue_script('phone','/phone.js');
}
function wp_localize_script($name,$key,$data) {$GLOBALS['config'][$key]=$data;}
function language_attributes() {}
function bloginfo($what) {echo 'UTF-8';}
function current_theme_supports($feature) {return false;}
function wp_head() {foreach ($GLOBALS['css'] as $file) echo '<link rel="stylesheet" href="'.$file.'">';}
function body_class($class) {echo 'class="'.$class.' pera-portal-page"';}
function wp_body_open() {}
function sanitize_hex_color($value) {return $value;}
function sanitize_key($value) {return $value;}
function esc_html($value) {return htmlspecialchars($value);}
function esc_attr($value) {return htmlspecialchars($value);}
function esc_url($value) {return htmlspecialchars($value);}
function wp_footer() {
    foreach ($GLOBALS['config'] ?? [] as $key=>$data) echo '<script>window.'.$key.'='.json_encode($data).'</script>';
    foreach ($GLOBALS['js'] ?? [] as $file) echo '<script src="'.$file.'"></script>';
}
function pera_desk_assets() {
    wp_enqueue_style('desk','/desk.css');
    wp_enqueue_script('desk','/desk.js');
    wp_localize_script('desk','PeraDeskConfig',['url'=>rest_url('api/clients'),'nonce'=>'fixture','stages'=>['Proposal'],'advisors'=>[],'scope'=>'7']);
}
if ($argv[1]==='quote') {
    class WP_Post {public $ID=1,$post_type='pera_quote';}
    function pera_portal_quote_find_by_token($s){return new WP_Post();}
    function pera_portal_quote_get_business_status($id){return 'active';}
    function get_query_var($key){return 'fixture';}
    function __($s){return $s;}
    function esc_html__($s){return $s;}
    function esc_html_e($s){echo $s;}
    function sanitize_text_field($s){return $s;}
    function wp_json_encode($value){return json_encode($value);}
    $fields=['_pera_quote_floor_plan_svg'=>'','_pera_quote_apartment_plan_attachment_id'=>'',
        '_pera_quote_payload_v1'=>json_encode(['office_name'=>'Pera Portal','office_style'=>pera_office_brand(),
            'reference'=>'P-123','expires_gmt'=>'2030-01-01','unit_code'=>'A12','building_title'=>'Garden Residences',
            'floor_label'=>'12','gross_size'=>'134 m²','net_size'=>'116 m²','unit_type'=>'2+1','issued_by'=>'Deniz',
            'price'=>820000,'currency'=>'USD','client_name'=>'Sample Customer'])];
    require __DIR__.'/../templates/portal-quote.php';
    exit;
}
if ($argv[1]==='viewer') {
    wp_enqueue_style('viewer','/portal-viewer.css');
    pera_office_header('buildings','Garden Residences');
    echo '<main>VIEWER_FIXTURE</main>';
    pera_office_footer();
    exit;
}
$_GET['office']=$argv[1];
require __DIR__.'/../templates/portal-landing.php';
