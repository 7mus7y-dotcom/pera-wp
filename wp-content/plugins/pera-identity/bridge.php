<?php
namespace Pera\Identity;

use Pera\Core\{IdentitySession,Policy,Staff,Workspace};

defined('ABSPATH') || exit;

final class Bridge
{
    private const COOKIE = '__Host-pera-id-state';
    private const LINK = '_pera_staff_oidc_link';

    private static function eligible($user): bool
    {
        return $user instanceof \WP_User && !is_multisite() && class_exists(Staff::class)
            && Staff::managed($user) && empty(array_diff(array_keys($user->caps),[Staff::ROLE]))
            && !user_can($user,'manage_options') && (Staff::record($user->ID)['active'] ?? false) === true;
    }

    private static function option(string $issuer, string $subject): string
    {
        return 'pera_oidc_'.hash('sha256',$issuer."\n".$subject);
    }

    public static function link(array $args): void
    {
        [$id,$sub] = array_pad($args,2,'');
        $user = ctype_digit((string)$id) ? get_userdata((int)$id) : false;
        $config = Provider::config('crm') ?? Provider::config('website');
        if (!$config || !self::eligible($user) || !preg_match('/^[1-9][0-9]{0,19}$/D',$sub)) {
            \WP_CLI::error('Configure Identity and specify an active dedicated staff ID and verified numeric Identity subject.');
        }
        $option = self::option($config['issuer'],$sub);
        if (get_user_meta($user->ID,self::LINK,true) || !add_option($option,$user->ID,'',false)) {
            \WP_CLI::error('A link already exists. Review it before making changes.');
        }
        if (!add_user_meta($user->ID,self::LINK,$option,true)) {
            delete_option($option);
            \WP_CLI::error('Link could not be saved.');
        }
        \WP_CLI::success('Staff account linked. Local permissions unchanged.');
    }

    public static function unlink(array $args): void
    {
        $id = (int)($args[0] ?? 0);
        $option = get_user_meta($id,self::LINK,true);
        if (!is_string($option) || !preg_match('/^pera_oidc_[a-f0-9]{64}$/D',$option)
            || (int)get_option($option) !== $id) \WP_CLI::error('No matching staff link.');
        delete_user_meta($id,self::LINK);
        delete_option($option);
        \WP_Session_Tokens::get_instance($id)->destroy_all();
        \WP_CLI::success('Link removed and WordPress sessions ended.');
    }

    private static function bind(int $id,string $link): bool
    {
        if (get_user_meta($id,self::LINK,true) || !add_option($link,$id,'',false)) return false;
        if (!add_user_meta($id,self::LINK,$link,true)) {
            delete_option($link);
            return false;
        }
        update_user_meta($id,'_pera_identity_only',1);
        \WP_Session_Tokens::get_instance($id)->destroy_all();
        return (bool)get_user_meta($id,'_pera_identity_only',true);
    }

    // Only a local administrator may approve a collision. The signed callback must
    // independently prove the selected subject, address and current application level.
    public static function approve(int $id,string $sub,string $issuer,string $password,bool $owner): bool
    {
        $actor = wp_get_current_user();
        $user = get_userdata($id);
        if (!$user || !current_user_can('manage_options') || !current_user_can('promote_users')
            || !preg_match('/^[1-9][0-9]{0,19}$/D',$sub) || !is_email($user->user_email)
            || !$password || strlen($password)>4096 || !wp_check_password($password,$actor->user_pass,$actor->ID)
            || get_user_meta($id,self::LINK,true)) return false;
        if ($owner ? $id !== $actor->ID : (!self::eligible($user) || !Staff::editable($user))) return false;
        $link = self::option($issuer,$sub);
        if (get_option($link)) return false;
        $approval = ['id'=>$id,'actor'=>$actor->ID,'owner'=>$owner,'email'=>strtolower($user->user_email),
            'expires'=>time()+600,'stamp'=>wp_hash($actor->user_pass.'|'.$user->user_pass)];
        return set_transient('pending_'.$link,$approval,600);
    }

    private static function provision(string $link,array $profile,bool $super): int
    {
        $existing = (int)get_option($link);
        if ($existing) return $existing;
        $email = $profile['email'] ?? null;
        if (!is_string($email) || !is_email($email) || strlen($email)>100
            || !is_string($profile['name'] ?? null) || !get_role(Staff::ROLE)) return 0;
        $approval = get_transient('pending_'.$link);
        $collision = (int)email_exists($email);
        $meta = ['_pera_identity_only'=>1];
        if ($collision || $approval) {
            if (!$collision || !is_array($approval) || $approval['id'] !== $collision
                || $approval['expires'] < time() || $approval['email'] !== strtolower($email)) return 0;
            $actor = get_userdata($approval['actor']);
            $user = get_userdata($collision);
            if (!$user || !$actor || !user_can($actor,'manage_options') || !user_can($actor,'promote_users')
                || !hash_equals($approval['stamp'],wp_hash($actor->user_pass.'|'.$user->user_pass))) return 0;
            if (!$approval['owner']) {
                if (!self::eligible($user) || !user_can($actor,'edit_user',$collision)
                    || !user_can($actor,'promote_user',$collision) || !delete_transient('pending_'.$link)) return 0;
                return self::bind($collision,$link) ? $collision : 0;
            }
            // Never issue a federated cookie for a WP administrator. Use a scoped
            // staff profile with no mailbox or independent password recovery.
            if (!$super || $actor->ID !== $collision || !delete_transient('pending_'.$link)) return 0;
            $meta['_pera_recovery_owner'] = $collision;
            $email = '';
        }
        $id = wp_insert_user([
            'user_login'=>'identity_'.substr(hash('sha256',$link),0,32),
            'user_email'=>$email,'display_name'=>sanitize_text_field($profile['name']),
            'user_pass'=>wp_generate_password(64,true,true),'role'=>Staff::ROLE,
            'meta_input'=>$meta,
        ]);
        if (is_wp_error($id)) return 0;
        if (!self::bind($id,$link)) return 0;
        update_user_meta($id,'_pera_staff_v1_'.get_current_blog_id(),['active'=>true,'rules'=>[]]);
        return $id;
    }

    private static function level(array $config,array $data,string $sub): ?string
    {
        $access = $data['access'] ?? [];
        $levels = $config['app']==='crm' ? ['own','team','manage'] : ['edit','publish','manage'];
        if (($data['sub'] ?? null)!==$sub || ($access['version'] ?? null)!==1 ||
            !in_array($access['level'] ?? null,$levels,true)) return null;
        return $access['level'];
    }

    public static function validSession(int $id, array $binding): bool
    {
        $app = $binding['app'] ?? '';
        $config = Provider::config($app);
        if (!$config || ($binding['client'] ?? null) !== $config['id']
            || ($binding['issuer'] ?? null) !== $config['issuer']
            || !self::eligible(get_userdata($id))) return false;
        $option = get_user_meta($id,self::LINK,true);
        if (!$option || $option !== ($binding['link'] ?? null) || (int)get_option($option) !== $id) return false;

        $data = Provider::status($config,$binding['handle'] ?? null);
        if (!$data || self::option($config['issuer'],$data['sub']) !== $option) return false;
        if (!empty($config['managed'])) {
            $level = self::level($config,$data,$data['sub']);
            if (!$level || ($binding['level'] ?? null)!==$level || !get_user_meta($id,'_pera_identity_only',true)) return false;
            $owner = (int)get_user_meta($id,'_pera_recovery_owner',true);
            if ($owner && (($data['access']['super_admin'] ?? false)!==true || $level!=='manage'
                || !user_can($owner,'manage_options'))) return false;
            IdentitySession::verified($id,$app,$level);
            return true;
        }
        if (get_user_meta($id,'_pera_identity_only',true)) return false;

        return Policy::allows(Staff::record($id),$app === 'crm' ? 'crm.clients.view' : 'website');
    }

    public static function choices(): void
    {
        foreach (['crm'=>'CRM','website'=>'Website'] as $app=>$title) {
            if (Provider::config($app)) {
                echo '<p><a class="pera-target" href="'.esc_url(home_url('/staff-identity/'.$app)).'">Sign in with Pera Identity · '.$title.'</a></p>';
            }
        }
    }

    private static function cookie(string $value): void
    {
        setcookie(self::COOKIE,$value,['expires'=>$value ? time()+300 : time()-3600,
            'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    }

    private static function fail(string $reason = 'Sign-in unavailable. Check your staff link and permissions with an administrator.'): never
    {
        wp_die(esc_html($reason),'Identity',['response'=>403]);
        exit;
    }

    public static function route(): void
    {
        if (!class_exists(Workspace::class) || !preg_match('~^staff-identity/(crm|website)(/callback)?$~D',Workspace::path(),$match)) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        $app = $match[1];
        $cfg = Provider::config($app);
        if (!$cfg || !is_ssl() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || 'https://'.($_SERVER['HTTP_HOST'] ?? '') !== untrailingslashit(home_url('/'))) self::fail();
        if (is_user_logged_in()) self::fail('Sign out of WordPress before starting a new Identity session.');

        if (empty($match[2])) {
            $state = bin2hex(random_bytes(32));
            $nonce = bin2hex(random_bytes(32));
            $verifier = bin2hex(random_bytes(32));
            $key = 'pera_id_'.hash('sha256',$state);
            $pending = compact('nonce','verifier','app') + ['issued'=>time(),'client'=>$cfg['id'],'issuer'=>$cfg['issuer']];
            if (!set_transient($key,$pending,300)) self::fail();
            self::cookie($state);
            $query = http_build_query([
                'response_type'=>'code','scope'=>'openid','client_id'=>$cfg['id'],'redirect_uri'=>$cfg['callback'],
                'state'=>$state,'nonce'=>$nonce,'code_challenge_method'=>'S256',
                'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),
            ],'','&',PHP_QUERY_RFC3986);
            wp_redirect($cfg['issuer'].'/oauth/authorize?'.$query,302);
            exit;
        }

        $state = $_GET['state'] ?? null;
        $cookie = $_COOKIE[self::COOKIE] ?? null;
        $code = $_GET['code'] ?? null;
        if (!is_string($state) || !preg_match('/^[0-9a-f]{64}$/D',$state)
            || !is_string($cookie) || !hash_equals($cookie,$state)) self::fail();
        self::cookie('');
        $key = 'pera_id_'.hash('sha256',$state);
        $pending = get_transient($key);
        delete_transient($key);
        if (!is_array($pending) || $pending['app'] !== $app || $pending['client'] !== $cfg['id']
            || $pending['issuer'] !== $cfg['issuer'] || time()-$pending['issued'] > 300
            || !is_string($code) || !$code || strlen($code)>16384 || isset($_GET['error'])) self::fail();
        try {
            [$subject,$handle,$profile] = Provider::subject($cfg,$pending,wp_unslash($code));
        } catch (\Throwable) {
            self::fail();
        }

        $link = self::option($cfg['issuer'],$subject);
        $id = (int)get_option($link);
        $binding = compact('link','app','handle') + ['client'=>$cfg['id'],'issuer'=>$cfg['issuer']];
        if (!empty($cfg['managed'])) {
            $status = Provider::status($cfg,$handle);
            $level = $status ? self::level($cfg,$status,$subject) : null;
            if (!$level || !is_array($profile) || ($profile['sub'] ?? null)!==$subject ||
                ($profile['version'] ?? null)!==1 || ($profile['level'] ?? null)!==$level) self::fail();
            $binding['level']=$level;
            $super = ($profile['super_admin'] ?? false) === true
                && ($status['access']['super_admin'] ?? false) === true && $level === 'manage';
            $id = self::provision($link,$profile,$super);
            if (!$id) self::fail('Existing account or conflicting link. Ask the site administrator to verify the account in Settings → Pera Identity.');
        }
        if (!$id || !self::validSession($id,$binding)) self::fail();
        $user = get_userdata($id);
        $apps = Workspace::apps($user);
        $editorial = $app==='website' && !empty($cfg['managed']);
        if (!$editorial && !isset($apps[$app === 'crm' ? 'crm' : 'manage'])) self::fail();

        $attach = static fn($session) => ['pera_identity'=>$binding] + $session;
        add_filter('attach_session_information',$attach,PHP_INT_MAX);
        $manager = \WP_Session_Tokens::get_instance($id);
        $token = $manager->create(time()+900);
        remove_filter('attach_session_information',$attach,PHP_INT_MAX);
        if (($manager->get($token)['pera_identity'] ?? null) !== $binding) {
            $manager->destroy($token);
            self::fail();
        }
        IdentitySession::capture(['token'=>$token],$user);
        wp_set_current_user($id);
        wp_set_auth_cookie($id,false,true,$token);
        do_action('wp_login',$user->user_login,$user);
        wp_safe_redirect($editorial ? admin_url() : home_url($app === 'crm' ? '/crm/' : '/manage/'),303);
        exit;
    }
}
