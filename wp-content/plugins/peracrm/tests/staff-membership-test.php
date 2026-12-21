<?php
// Standalone regression for the CRM login/membership and Portal redirect boundary.
define('ABSPATH', __DIR__);
define('PERACRM_TARGET_BLOG_ID', 2);
$GLOBALS['blog'] = 2;
$GLOBALS['memberships'] = [];
$GLOBALS['stack'] = [];
$GLOBALS['role_writes'] = 0;
function add_action(...$args) {}
function add_filter(...$args) {}
function is_multisite() { return true; }
function is_super_admin($id) { return false; }
function get_current_blog_id() { return $GLOBALS['blog']; }
function get_blog_details($id) { return (object)['blog_id'=>$id]; }
function switch_to_blog($id) { $GLOBALS['stack'][]=$GLOBALS['blog']; $GLOBALS['blog']=$id; }
function restore_current_blog() { $GLOBALS['blog']=array_pop($GLOBALS['stack']); }
function is_user_member_of_blog($id,$blog) { return isset($GLOBALS['memberships'][$blog][$id]); }
function add_user_to_blog($blog,$id,$role) { $GLOBALS['memberships'][$blog][$id]=[$role]; return true; }
function wp_roles() { return new class { function for_site($id) {} function is_role($role) { return true; } }; }
function sanitize_key($s) { return $s; }
function user_can($user,$cap) { return false; } // Explicit roles must work even before caps are provisioned.
function get_user_by($key,$id) { return new WP_User($id); }
function untrailingslashit($s) { return rtrim($s,'/'); }
function trailingslashit($s) { return rtrim($s,'/').'/'; }
function home_url($path) { return 'https://example.test'.$path; }
function admin_url() { return home_url('/wp-admin/'); }
function wp_validate_redirect($s,$fallback) { return strpos($s,'https://example.test/')===0 ? $s : $fallback; }
function wp_parse_url($s,$part) { return parse_url($s,$part); }
class WP_User {
    public $ID;
    public $roles;
    public $user_email = 'fixture@example.test';
    function __construct($id) {
        $this->ID=$id;
        $this->roles=$GLOBALS['memberships'][get_current_blog_id()][$id] ?? [];
    }
    function set_role($role) {
        $GLOBALS['role_writes']++;
        $GLOBALS['memberships'][get_current_blog_id()][$this->ID]=[$role];
        $this->roles=[$role];
    }
}
function check($condition,$message) { if (!$condition) throw new RuntimeException($message); }
require __DIR__.'/../inc/services/user_membership_service.php';
require __DIR__.'/../inc/services/user_link_service.php';
require __DIR__.'/../../pera-portal/includes/accounts.php';

$portal_roles=array_keys(pera_portal_team_roles());
foreach (array_merge(['administrator','manager','employee'],$portal_roles) as $role) {
    $GLOBALS['memberships']=[1=>[98=>['subscriber']],2=>[98=>[$role]]];
    foreach ([2,1] as $blog) {
        $GLOBALS['blog']=$blog;
        $user=new WP_User(98);
        $before=$GLOBALS['role_writes'];
        for ($i=0;$i<2;$i++) peracrm_membership_on_wp_login('fixture',$user);
        check(peracrm_autolink_user_to_client($user)===0,'Autolink must skip '.$role);
        $result=peracrm_membership_ensure_lead_on_target_blog(98,'enquiry_ingest');
        check($result['ok'] && !$result['role_assigned'],'Ingest must preserve '.$role);
        check($GLOBALS['memberships'][2][98]===[$role],'Role overwritten: '.$role);
        check($GLOBALS['role_writes']===$before,'Unexpected role mutation: '.$role);
        check(get_current_blog_id()===$blog && !$GLOBALS['stack'],'Blog context leaked');
    }
    if (in_array($role,$portal_roles,true)) {
        $GLOBALS['blog']=2; $user=new WP_User(98);
        foreach (['','/wp-admin/','/client-portal/','/de/my-favourites/'] as $path) {
            $requested=$path==='' ? '' : home_url($path);
            check(pera_portal_login_redirect($requested,$requested,$user)===home_url('/portal/'),'Portal default redirect: '.$role);
        }
        $deep=home_url('/portal/building/123/');
        check(pera_portal_login_redirect($deep,$deep,$user)===$deep,'Deep link lost');
    }
}
$GLOBALS['blog']=1;
$GLOBALS['memberships']=[1=>[98=>['subscriber']],2=>[98=>['subscriber']]];
peracrm_membership_on_wp_login('fixture',new WP_User(98));
check($GLOBALS['memberships'][2][98]===['lead'],'Public subscriber must still become a lead');
check(get_current_blog_id()===1 && !$GLOBALS['stack'],'Public login leaked blog context');
echo "Staff membership and Portal redirect regressions passed\n";
