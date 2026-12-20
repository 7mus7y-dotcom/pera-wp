<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
define('PERA_PORTAL_ACCESS_MODE','dedicated_cap');
function plugin_dir_path($file){return dirname($file).'/';}
function plugin_dir_url($file){return 'https://portal.test/';}
function add_action($name,$fn,...$args){$GLOBALS['hooks'][$name][]=$fn;}
function add_shortcode(...$args){}
function add_filter(...$args){}
function register_activation_hook(...$args){}
function register_deactivation_hook(...$args){}
function check($yes){if (!$yes) throw new Exception('Check line '.debug_backtrace()[0]['line']);}
function wp_timezone(){return new DateTimeZone('Europe/Istanbul');}
function get_current_user_id(){return 7;}
function current_user_can($key){return user_can(wp_get_current_user(),$key);}
function user_can($user,$key){return in_array($key,$user->caps,true);}
function wp_get_current_user(){return $GLOBALS['user'];}
function is_multisite(){return false;}
class WP_User {public $ID=7;function __construct(public $caps){}}
function get_option($key,$default=false){return $GLOBALS['options'][$key] ?? $default;}
function sanitize_text_field($s){return trim(strip_tags($s));}
function absint($s){return abs((int)$s);}
function wp_json_encode($data){return json_encode($data);}
require dirname(__DIR__).'/pera-portal.php';
foreach (pera_portal_team_roles() as $role=>[$name,$caps]) {
    $user=new WP_User($caps);
    $pages=pera_office_pages();
    if ($role==='pera_portal_reception') check(array_keys($pages)===['reception']);
    if ($role==='pera_portal_agent') check(array_keys($pages)===['partners']);
    if ($role==='pera_portal_investor') check(array_keys($pages)===['performance']);
    check(isset($pages['contracts'])===in_array($role,['pera_portal_admin','pera_portal_manager'],true));
    check(!isset($pages['setup']));
}
$user=new WP_User(['manage_options']);
foreach (pera_suite_pages() as $page=>$title) check(is_file(dirname(__DIR__).'/assets/dist/'.$page.'.js'));
$plan=pera_contract_schedule(10000,3,'2028-01-31');
check(array_column($plan,'amount')===[3334,3333,3333]);
check(array_column($plan,'date')===['2028-01-31','2028-02-29','2028-03-31']);
check(pera_performance_range('2026-11-01','2026-11-30')[2]===30);
check(pera_suite_contact(['name'=>'Ada','phone'=>'0090 (555) 111-2233'])['phone']==='+905551112233');
$options['pera_office_language']='tr';
check(pera_suite_label('Inventory')==='Stok');
echo "Plugin bootstrap, role surfaces, dates, rounding, contacts and translations passed.\n";
