<?php
// Loaded as a mu-plugin only on a disposable CI installation.
if (!defined('ABSPATH') || getenv('PERA_FIXTURE') !== 'yes-ci-only') exit;
if (PHP_SAPI === 'cli-server') $_SERVER['HTTPS']='on';
define('FIXTURE_MANAGED',file_exists(ABSPATH.'managed.fixture'));
if (!FIXTURE_MANAGED) define('PERA_IDENTITY_ENABLED',true);
define('PERA_IDENTITY_ISSUER','https://issuer.example.test');
define('PERA_IDENTITY_CRM_ID','crm-test');
define('PERA_IDENTITY_CRM_SECRET','crm-test-only');
define('PERA_IDENTITY_WEBSITE_ID','website-test');
define('PERA_IDENTITY_WEBSITE_SECRET','website-test-only');

add_action('plugins_loaded',static function(){
    require_once WP_PLUGIN_DIR.'/peracrm/inc/helpers.php';
});
add_action('template_redirect',static function(){
    if ($_SERVER['REQUEST_URI'] === '/fixture-caps') wp_send_json([current_user_can('edit_posts'),current_user_can('publish_posts'),current_user_can('manage_options'),current_user_can('peracrm_manage_assignments')]);
    if ($_SERVER['REQUEST_URI'] !== '/fixture-check') return;
    wp_send_json([get_current_user_id(),peracrm_user_can_access_crm(),current_user_can('pera_access_manage_dashboard'),
        \Pera\Core\Policy::permitted('website.properties.view') && get_current_user_id() > 0]);
},-500);
add_filter('pre_http_request',static function($pre,$args,$url){
    $issuer = PERA_IDENTITY_ISSUER;
    if (!str_starts_with($url,$issuer.'/')) return new WP_Error('blocked');
    $reply = fn ($data)=>['response'=>['code'=>200,'message'=>'OK'],'body'=>wp_json_encode($data),'headers'=>[],'cookies'=>[]];
    $owner = (bool)get_option('fixture_owner');
    $super = $owner && !get_option('fixture_demoted');
    $level = fn($app)=>$owner ? 'manage' : ($app==='crm'?'own':'publish');
    if ($url===$issuer.'/oauth/pair') {
        $app=$args['body']['app'];
        return $reply(['app'=>$app,'client_id'=>$app==='crm'?'11111111-1111-4111-8111-111111111111':'22222222-2222-4222-8222-222222222222','client_secret'=>str_repeat('x',40)]);
    }
    if ($url===$issuer.'/.well-known/openid-configuration') return $reply([
        'issuer'=>$issuer,'authorization_endpoint'=>$issuer.'/oauth/authorize',
        'token_endpoint'=>$issuer.'/oauth/token','jwks_uri'=>$issuer.'/oauth/jwks',
    ]);
    static $key;
    $key ??= openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    $encode = fn ($v)=>rtrim(strtr(base64_encode($v),'+/','-_'),'=');
    if ($url===$issuer.'/oauth/jwks') {
        $rsa = openssl_pkey_get_details($key)['rsa'];
        return $reply(['keys'=>[['kid'=>'test','kty'=>'RSA','use'=>'sig','alg'=>'RS256','e'=>$encode($rsa['e']),'n'=>$encode($rsa['n'])]]]);
    }
    if ($url===$issuer.'/oauth/session-status') {
        $app = FIXTURE_MANAGED ? ($args['body']['client_id'][0]==='1'?'crm':'website') : explode('-',$args['body']['client_id'])[0];
        if (($args['headers']['Authorization'] ?? '') !== 'Bearer '.hash('sha256',$app)) return new WP_Error('handle');
        return $reply(['active'=>get_option('fixture_revoked')!==$app,'sub'=>$owner ? '888' : (FIXTURE_MANAGED?'777':'511'),'pera_application'=>$app,'access'=>['super_admin'=>$super,'version'=>1,'level'=>$level($app)]]);
    }
    if ($url!==$issuer.'/oauth/token') return new WP_Error('unknown');
    $body=$args['body'];
    [$app,$nonce,$challenge,$subject,$issued]=explode('.',$body['code']);
    if ((!FIXTURE_MANAGED && ($body['client_id']!==$app.'-test' || $body['client_secret']!==$app.'-test-only')) || (FIXTURE_MANAGED && $body['client_secret']!==str_repeat('x',40))
        || $body['redirect_uri']!=="https://staff.example.test/staff-identity/$app/callback"
        || $body['grant_type']!=='authorization_code'
        || $encode(hash('sha256',$body['code_verifier'],true))!==$challenge) return new WP_Error('exchange');
    $dir=WP_PLUGIN_DIR.'/pera-identity/vendor/php-jwt/src/';
    require_once $dir.'JWT.php';
    $jwt=\Pera\Identity\Vendor\JWT\JWT::encode(['iss'=>$issuer,'sub'=>$subject,'aud'=>$body['client_id'],
        'iat'=>time(),'exp'=>time()+3600,'nonce'=>$nonce],$key,'RS256','test');
    return $reply(['pera_staff'=>['version'=>1,'name'=>'Demo','super_admin'=>$super,'email'=>$owner ? get_userdata(1)->user_email : 'new@example.test','sub'=>$subject,'level'=>$level($app)],'id_token'=>$jwt,'pera_application'=>$issued,'pera_session'=>hash('sha256',$app)]);
},10,3);
