<?php
// Run with PHP CLI. No WordPress database, real emails or network requests.
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);
class WP_Error { public function __construct(...$args) {} }
class WP_User {
    public $ID = 7, $roles = ['lead'], $user_email = 'sample@example.test', $first_name = 'Example';
}
class Redirect extends Exception {}
function wp_safe_redirect($url) { throw new Redirect($url); }
function check($ok, $label) { if (!$ok) throw new RuntimeException($label); }
function add_action(...$args) {}
function add_filter(...$args) {}
function do_action(...$args) {}
function register_activation_hook(...$args) {}
function get_userdata($id) { return $GLOBALS['user']; }
function user_can(...$args) { return false; }
function is_multisite() { return false; }
function is_page($slug) { return $slug === 'register'; }
function home_url($path) { return 'https://example.test'.$path; }
function wp_validate_redirect($url,$fallback) { return $url; }
function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
function wp_unslash($x) { return $x; }
function sanitize_text_field($x) { return $x; }
function esc_url($x) { return $x; }
function __($x) { return $x; }
function absint($x) { return abs((int)$x); }
function get_post_type($id) { return $id === 99 ? 'page' : 'property'; }
function get_post_status($id) { return $id === 98 ? 'draft' : 'publish'; }
function pera_ml_country_visible($id) { return $id !== 97; }
function get_user_meta($id,$key,$single) { return $GLOBALS['meta'][$key] ?? ''; }
function update_user_meta($id,$key,$value) { $GLOBALS['meta'][$key]=$value; return true; }
function delete_user_meta($id,$key,$value=null) { unset($GLOBALS['meta'][$key]); return true; }
function wp_check_password($token,$hash) { return $token === 'fixture' && $hash === 'hash'; }
function peracrm_with_target_blog($fn) { return $fn(); }
function peracrm_get_client_linked_user_id($id) { return $GLOBALS['owner']; }
function peracrm_sync_public_registration_to_client($id,$args) {
    $GLOBALS['calls']++;
    update_user_meta($id,'crm_client_id',43);
    return ['ok'=>true];
}
require dirname(__DIR__).'/pera-client-accounts.php';
$user=new WP_User();
$owner=7;
$calls=0;
$meta=['pera_registered_via_public_form'=>'1','pera_email_verified'=>'0','pera_favourites'=>[2,3]];
check(pera_accounts_authenticate($user) instanceof WP_Error,'pending login');
pera_accounts_sync(7);
check(!$calls,'no unverified sync');
$user->roles[]='employee';
check(!pera_accounts_public_user($user) && pera_accounts_authenticate($user)===$user,'mixed role');
$user->roles=['lead'];
$_GET=['pera_verify_email'=>7,'token'=>'fixture'];
foreach (['expired','success','invalid'] as $expected) {
    if ($expected !== 'invalid') {
        $meta['pera_email_verification_token']='hash';
        $meta['pera_email_verification_sent_at']=time()-($expected==='expired'?49:1)*3600;
    }
    try { pera_public_register_handle_verification_request(); throw new RuntimeException('missing redirect'); }
    catch (Redirect $r) { check(str_contains($r->getMessage(),'verify_status='.$expected),$expected); }
}
pera_accounts_sync(7);
check($calls===1 && pera_accounts_authenticate($user)===$user,'single registration sync');
check(pera_accounts_client_id(7)===43,'matched owner');
$owner=8;
check(!pera_accounts_client_id(7),'mismatched owner');
check(pera_accounts_merge_favourites(7,[2,4,4,-1,97,98,99]),'merge');
check(pera_get_user_favourites(7)===[2,3,4],'valid ordered unique IDs');
echo "Account regression checks passed\n";
