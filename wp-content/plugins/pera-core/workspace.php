<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

final class Workspace
{
    public const ACCOUNT_URL = 'https://account.peraproperty.com/';

    public static function apps($user): array
    {
        $apps = [];
        if (function_exists('peracrm_user_can_access_crm') && peracrm_user_can_access_crm($user->ID)) $apps['crm']='CRM';
        if (function_exists('pera_portal_user_can_access') && pera_portal_user_can_access($user->ID)) $apps['portal']='Portal';
        if (class_exists('Pera_Manage') && user_can($user,'pera_access_manage_dashboard')) $apps['manage']='Website';
        return $apps;
    }

    public static function path(): string
    {
        $path = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $base = trailingslashit((string)wp_parse_url(home_url('/'), PHP_URL_PATH));
        return is_string($path) && str_starts_with($path,$base) ? trim(substr($path,strlen($base)),'/') : '';
    }

    public static function loginUrl($url,$redirect,$force)
    {
        if ($force || !$redirect) return $url;
        foreach (['crm','portal','manage','workspace'] as $app) {
            if (str_starts_with($redirect, home_url("/$app/"))) {
                return add_query_arg('redirect_to',rawurlencode($redirect),home_url('/login/'));
            }
        }
        return $url;
    }

    public static function preferred($user, array $apps): string
    {
        $choice = get_user_meta($user->ID, '_pera_home_' . get_current_blog_id(), true);
        if (is_string($choice) && isset($apps[$choice])) return home_url("/$choice/");
        if (count($apps) === 1) return home_url('/'.array_key_first($apps).'/');
        return home_url('/workspace/');
    }

    public static function target($user,$requested): string
    {
        $apps = self::apps($user);
        $target = is_string($requested) ? wp_validate_redirect($requested, '') : '';
        foreach ($apps as $app=>$label) {
            if (str_starts_with($target,home_url("/$app/"))) return $target;
        }
        return self::preferred($user,$apps);
    }

    public static function switcher(): void
    {
        if (!is_user_logged_in() || !in_array(explode('/',self::path())[0],['crm','portal','manage'],true)) return;
        if (str_starts_with(self::path(),'portal/quote/') || ($_GET['office'] ?? '') === 'watch') return;
        if (!self::apps(wp_get_current_user())) return;
        self::styles();
        echo '<a data-pera-ui-tokens class="pera-jump" href="'.esc_url(home_url('/workspace/')).'">My workspace ↗</a>';
    }

    private static function styles(): void
    {
        foreach (['vendor/pera-ui/identity.css','workspace.css'] as $file) {
            echo '<link rel="stylesheet" href="'.esc_url(plugins_url($file,__FILE__).'?v=0.4.0').'">';
        }
    }

    public static function route(): void
    {
        $path = self::path();
        if (!in_array($path,['login','workspace','manage'],true)) return;
        $user = wp_get_current_user();
        if ($path==='manage' && !Staff::managed($user)) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Frame-Options: SAMEORIGIN');
        $target = is_string($_GET['redirect_to'] ?? null) ? wp_validate_redirect(wp_unslash($_GET['redirect_to']),'') : '';
        $login = $path==='login';
        if ($login && is_user_logged_in()) {
            wp_safe_redirect(self::apps($user) ? self::target($user,$target) : home_url('/'));
            exit;
        }
        if (!$login && !is_user_logged_in()) {
            wp_safe_redirect(home_url('/login/'));
            exit;
        }
        $apps = $login ? [] : self::apps($user);
        if (!$login && !$apps) Policy::deny();
        if ($path==='manage' && !isset($apps['manage'])) Policy::deny();
        if (!$login && ($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
            if ($path==='manage') StaffSite::submit();
            check_admin_referer('pera_workspace');
            $choice = $_POST['start'] ?? '';
            if (!is_string($choice) || ($choice !== '' && !isset($apps[$choice]))) Policy::deny();
            update_user_meta($user->ID,'_pera_home_'.get_current_blog_id(),$choice);
            wp_safe_redirect(home_url('/workspace/?saved=1'),303);
            exit;
        }
        status_header(200);
        $logo = apply_filters('pera_staff_logo_url',plugins_url('vendor/pera-ui/pera.svg',__FILE__));
        $title = $login ? 'Staff sign in' : ($path==='manage' ? 'Website' : 'My workspace');
        ?>
        <!doctype html><html lang="en" data-pera-ui><head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?php echo esc_html($title.' · '.get_bloginfo('name')); ?></title>
        <?php self::styles(); ?></head><body class="pera-work">
        <?php if ($login) : ?>
        <main class="pera-sign">
            <div class="pera-brand"><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr(get_bloginfo('name')); ?>"><span>STAFF WORKSPACE</span></div>
            <section class="pera-login">
                <h1>Sign in</h1><p>Use your staff account to open your workspace.</p>
                <?php wp_login_form(['redirect'=>$target ?: home_url('/workspace/'),'label_username'=>'Work email or username','label_log_in'=>'Sign in','required_username'=>true,'required_password'=>true]); ?>
                <?php do_action('pera_staff_login_choices'); ?>
                <div class="pera-line"><a href="<?php echo esc_url(wp_lostpassword_url(home_url('/login/'))); ?>">Forgot password?</a>
                <?php if (get_page_by_path('client-login') || function_exists('pera_get_logged_in_auth_redirect_url')) : ?><a href="<?php echo esc_url(home_url('/client-login/')); ?>">Client login</a><?php endif; ?></div>
                <script>const p=document.querySelector('.pera-login input[type=password]');if(p){const b=document.createElement('button');b.type='button';b.className='pera-reveal';b.textContent='Show password';b.setAttribute('aria-controls',p.id);b.onclick=()=>{p.type=p.type==='password'?'text':'password';b.textContent=p.type==='password'?'Show password':'Hide password'};p.after(b)}</script>
            </section>
        </main>
        <?php else : ?>
        <main><nav><a href="<?php echo esc_url(home_url('/workspace/')); ?>">My workspace</a>
        <span><?php echo esc_html($user->display_name); ?></span>
        <a href="<?php echo esc_url(wp_logout_url(home_url('/login/'))); ?>">Sign out</a></nav>
        <?php if ($path==='manage') : StaffSite::render(); else : ?>
        <h1>Choose an application</h1>
        <div class="pera-apps">
        <?php foreach ($apps as $key=>$label) : ?>
            <a class="pera-target" href="<?php echo esc_url(home_url("/$key/")); ?>"><?php echo esc_html($label); ?> <span>→</span></a>
        <?php endforeach; ?>
            <a class="pera-target" href="<?php echo esc_url(self::ACCOUNT_URL); ?>">Account <span aria-hidden="true">→</span></a>
        </div>
        <?php if (isset($apps['manage']) && current_user_can('manage_options')) : ?>
            <p><a href="<?php echo esc_url(home_url('/manage/users/')); ?>">Users &amp; access →</a></p>
        <?php endif; ?>
        <form method="post" class="pera-tile">
            <?php wp_nonce_field('pera_workspace'); ?>
            <label>After signing in
                <select name="start"><option value="">Choose automatically</option>
                <?php foreach ($apps as $key=>$label) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected(get_user_meta($user->ID,'_pera_home_'.get_current_blog_id(),true),$key); ?>>Open <?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <button>Save preference</button>
            <?php if (isset($_GET['saved'])) echo '<span role="status"> Preference saved.</span>'; ?>
        </form>
        <?php endif; ?></main>
        <?php endif; ?></body></html>
        <?php
        exit;
    }
}
