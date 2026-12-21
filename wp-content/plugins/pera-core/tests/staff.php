<?php
if (defined('ABSPATH') || (PHP_SAPI !== 'cli' && !defined('TEST_MODE'))) exit;
define('ABSPATH', '/');
if (!defined('TEST_MODE')) define('TEST_MODE', $argv[1] ?? 'reuse_crm');
define('PERA_PORTAL_ACCESS_MODE', TEST_MODE);
use Pera\Core\Staff;
use Pera\Core\AccessPlans;
require dirname(__DIR__) . '/pera-core.php';
$plugins = dirname(__DIR__, 2);
require $plugins . '/peracrm/inc/helpers.php';
require $plugins . '/pera-portal/includes/config.php';
require $plugins . '/pera-portal/includes/capabilities.php';

class WP_User {
    public array $roles = ['pera_core_staff'];
    public string $user_login = 'test';
    public function __construct(public int $ID) {}
}
class WP_Session_Tokens {
    static function get_instance($id) { return new self; }
    function destroy_all() { $GLOBALS['ended'] = true; }
}
function is_multisite(){return false;}
function get_current_blog_id(){return 1;}
function get_current_user_id(){return 1;}
function wp_get_current_user(){return $GLOBALS['person'];}
function get_userdata($id){return $id===2 ? wp_get_current_user() : false;}
function user_can($user,$cap){return !empty(Staff::caps([],[],[],$user)[$cap]);}
function current_user_can($cap){return $GLOBALS['admin'] || user_can(wp_get_current_user(),$cap);}
function get_user_meta($id,$key,$single){return str_starts_with($key,'_pera_home_') ? ($GLOBALS['home']??'') : ($GLOBALS['record'] ?? '');}
function add_user_meta($id,$key,$next,$unique){$GLOBALS['record']=$next;return true;}
function update_user_meta($id,$key,$next,$old){
    if ($old!==$GLOBALS['record']) return false;
    $GLOBALS['record']=$next;
    return true;
}
function wp_validate_redirect($s,$fallback){return $s;}
function home_url($s){return 'https://test.local'.$s;}
function wp_generate_uuid4(){static $n=0;return 'id-'.(++$n);}
function wp_generate_password($length){return 'placeholder';}
function wp_insert_user($args){check_staff($args['role']===Staff::ROLE);return 2;}
function get_role($name){return (object)['capabilities'=>['read'=>true]];}
function is_email($s){return true;}
function username_exists($email){return false;}
function email_exists($email){return $email==='used@example.test';}
function is_wp_error($result){return false;}
function sanitize_text_field($s){return trim($s);}
function retrieve_password($login){$GLOBALS['emails']++;return true;}
function wp_unslash($s){return $s;}
function esc_html($s){return $s;}
function wp_die($s,$title,$args){throw new RuntimeException($s,$args['response']);}
function check_admin_referer($key){
    if ($key!=='pera_staff'||empty($_POST['nonce'])) throw new RuntimeException('nonce',403);
}
function add_query_arg($args,$url){return $url;}
function wp_safe_redirect($url,$code){throw new RuntimeException('redirect',$code);}
function check_staff($ok){if(!$ok)throw new Exception('Staff check failed');}
function submit_staff($status){
    try {Staff::submit('/manage/users/');}
    catch(RuntimeException $e){if ($e->getCode()!==$status)throw $e;return;}
    throw new Exception('Missing response');
}

$person=new WP_User(2);
$emails=0;
$admin=false;
$_POST=['staff_action'=>'create','email'=>'used@example.test','person'=>'Test','complete'=>1,'keys'=>['crm','crm.clients','crm.clients.view'],'confirm'=>'yes'];
submit_staff(403);
$admin=true;
submit_staff(403);
$_POST['nonce']=1;
submit_staff(400);
$_POST['email']='fresh@example.test';
submit_staff(303);
check_staff($emails===0);
$admin=false;
check_staff(peracrm_user_can_access_crm() && peracrm_user_is_staff(2));
check_staff(!pera_portal_current_user_can_access() && !current_user_can('pera_access_manage_dashboard'));
check_staff(Staff::redirect('', '', $person)===home_url('/crm/'));
$admin=true;
$_POST=['staff_action'=>'update','staff_id'=>2,'nonce'=>1,'confirm'=>'yes','complete'=>1,'keys'=>['crm','crm.clients','crm.clients.view','portal','portal.inventory','portal.inventory.view'],'scope'=>'all'];
foreach (['administrator','lead','client','employee'] as $role) {
    $person->roles=[$role];
    submit_staff(403);
}
$person->roles=[Staff::ROLE];
submit_staff(409);
$_POST['revision']=AccessPlans::revision($record);
submit_staff(303);
$admin=false;
check_staff(pera_portal_current_user_can_access() && !pera_portal_current_user_can_create_quotes());
check_staff(Staff::redirect('', home_url('/portal/?test=1'), $person)===home_url('/portal/?test=1'));
$admin=true;
check_staff(Staff::redirect('', '', $person)===home_url('/workspace/'));
$home='portal';
check_staff(Staff::redirect('', '', $person)===home_url('/portal/'));
$_POST['keys']=['portal','portal.inventory','portal.inventory.view','portal.quotes','portal.quotes.create'];
$_POST['revision']=AccessPlans::revision($record);
submit_staff(303);
$admin=false;
check_staff(!peracrm_user_can_access_crm() && !peracrm_user_is_staff(2));
check_staff(pera_portal_current_user_can_create_quotes() && !pera_portal_current_user_can_manage_quotes());
$admin=true;
$_POST['staff_action']='invite';
$_POST['revision']=AccessPlans::revision($record);
submit_staff(303);
check_staff($emails===1);
$_POST['staff_action']='pause';
$_POST['revision']=AccessPlans::revision($record);
submit_staff(303);
$admin=false;
check_staff($ended && !peracrm_user_can_access_crm() && !pera_portal_current_user_can_access());
echo "Staff passed\n";
