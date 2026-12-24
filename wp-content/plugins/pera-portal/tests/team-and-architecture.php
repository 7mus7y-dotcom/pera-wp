<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('PERA_PORTAL_ACCESS_MODE', 'dedicated_cap');
define('PERA_PORTAL_ACCESS_CAP', 'access_pera_portal');
function check($ok) { if (!$ok) throw new Exception('Assertion failed on line '.debug_backtrace()[0]['line']); }
function add_action($key,$callback) { $GLOBALS['hooks'][$key][] = $callback; }
function add_filter($key,$callback) { add_action($key,$callback); }
function get_role($key) { return $GLOBALS['roles'][$key] ?? null; }
function add_role($key,$name,$caps) { return $GLOBALS['roles'][$key] = $caps; }
function get_option($key) { return $GLOBALS['options'][$key] ?? ''; }
function update_option($key,$value) { $GLOBALS['options'][$key]=$value; }
function is_multisite() { return false; }
class WP_User {
    public $ID=1;
    function __construct(public $caps) {}
}
function get_userdata($id) { return $GLOBALS['account']; }
function wp_get_current_user() { return $GLOBALS['account']; }
function current_user_can($cap) { return user_can(wp_get_current_user(),$cap); }
function user_can($user,$cap) { return !empty($user->caps[$cap]); }
function peracrm_user_can_access_crm($id) { return true; }
function get_post_type($id) { return $id===2 || $id===3 ? 'pera_floor' : 'pera_unit'; }
function get_post_meta($id,$key,$single) {
    return $key==='building' ? 1 : ($id===21 ? 2 : 3);
}
function wp_attachment_is_image($id) { return $id===42; }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
require __DIR__.'/../includes/capabilities.php';
require __DIR__.'/../includes/accounts.php';
require __DIR__.'/../includes/architecture.php';
$hooks['init'][0]();
check(count($roles)===7);
foreach ($roles as $role=>$caps) {
    $account = new WP_User($caps);
    if (!isset($caps['access_pera_portal'])) {
        check(!pera_portal_current_user_can_access() && !pera_portal_inventory_access() && !pera_portal_current_user_can_create_quotes());
        continue;
    }
    check(pera_portal_current_user_can_access() && pera_portal_user_can_access(1));
    check(pera_portal_current_user_can_create_quotes()===($role!=='pera_portal_calls'));
    check(pera_portal_current_user_can_revoke_quotes()===in_array($role,['pera_portal_manager','pera_portal_admin'],true));
    check(current_user_can('pera_portal_manage_clients')===in_array($role,['pera_portal_manager','pera_portal_admin'],true));
    check(current_user_can('pera_portal_manage_reservations')===in_array($role,['pera_portal_manager','pera_portal_admin'],true));
    check(pera_portal_inventory_access()===($role==='pera_portal_admin'));
    check(current_user_can('pera_portal_manage_payment_plans')===($role==='pera_portal_admin'));
    check(!current_user_can('manage_options') && !current_user_can('promote_users'));
}
$account = new WP_User(['edit_posts'=>true]);
check(!pera_portal_current_user_can_access() && !pera_portal_current_user_can_create_quotes());
$account = new WP_User(['manage_options'=>true]);
check(pera_portal_inventory_access());
$args=$hooks['register_post_type_args'][0]([], 'pera_unit');
check($args['map_meta_cap'] && $args['capabilities']['edit_posts']==='pera_portal_manage_inventory');
check($hooks['register_post_type_args'][0]([], 'post')===[]);
$input=file_get_contents(__DIR__.'/../assets/src/explorer/site-example.json');
$site=pera_portal_validate_model(1,$input);
check($site['floors'][1]['units'][0]['id']===31);
$site['floors'][1]['units'][0]['rooms']=[['label'=>'Kitchen','x'=>15,'y'=>80,'photo_id'=>42]];
check(pera_portal_validate_model(1,json_encode($site))['floors'][1]['units'][0]['rooms'][0]['label']==='Kitchen');
foreach (['id'=>21,'facades'=>[15],'outline'=>[[0,0],[1,1],[2,2]],'tour'=>'javascript:fake','photo_id'=>93] as $field=>$value) {
    $bad=$site;
    $bad['floors'][1]['units'][0][$field]=$value;
    try {
        pera_portal_validate_model(1,json_encode($bad));
        check(false);
    } catch (InvalidArgumentException $expected) {}
}
try {
    pera_portal_validate_model(9,$input);
    check(false);
} catch (InvalidArgumentException $expected) {}
echo "Portal role matrix, dedicated access and geometry checks passed.\n";

$schematic = $site;
$schematic['source']='schematic';
foreach ($schematic['floors'] as &$floor) {
    foreach ($floor['units'] as &$unit) $unit['facades']=[];
    unset($unit);
}
unset($floor);
check(pera_portal_validate_model(1,json_encode($schematic))['source']==='schematic');
$schematic['floors'][1]['units'][0]['facades']=[0];
try {pera_portal_validate_model(1,json_encode($schematic));check(false);} catch (InvalidArgumentException $e) {}
echo "Schematic source validation passed.\n";
