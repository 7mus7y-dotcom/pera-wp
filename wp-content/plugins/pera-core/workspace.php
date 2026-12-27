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

    private static function styles(bool $shared = false): void
    {
        foreach ($shared ? ['workspace.css'] : ['vendor/pera-ui/identity.css','workspace.css'] as $file) {
            echo '<link rel="stylesheet" href="'.esc_url(plugins_url($file,__FILE__).'?v='.filemtime(__DIR__.'/'.$file)).'">';
        }
    }

    // Prefer the same opt-in Pera UI used by Manage; Core remains usable on its own.
    private static function workspaceUi(): string
    {
        if (function_exists('pera_ui_enqueue') && defined('PERA_UI_VERSION') && 1 === (int) PERA_UI_VERSION) {
            pera_ui_enqueue();
            return PERA_UI_ASSETS;
        }
        // Manage can use its own bundled v1 kit when Pera UI is inactive.
        // Reuse the installed asset kit without loading the Manage application.
        if (!defined('PERA_UI_VERSION') || 1 === (int) PERA_UI_VERSION) {
            foreach (['pera-ui/assets/','pera-manage/vendor/pera-ui/assets/'] as $path) {
                $loader = WP_PLUGIN_DIR.'/'.$path.'loader.php';
                if (!is_readable($loader)) continue;
                require_once $loader;
                if (!function_exists('pera_ui_v1_load')) continue;
                $base = trailingslashit(plugins_url($path));
                pera_ui_v1_load($base,(string)filemtime($loader));
                return $base;
            }
        }
        return '';
    }

    private static function workspaceView($user, array $apps, string $logo, string $ui): void
    {
        $links = $apps + ['account'=>'Account'];
        $icons = ['crm'=>'users','portal'=>'building','manage'=>'property','account'=>'shield-check'];
        $url = static fn($key) => $key === 'account' ? self::ACCOUNT_URL : home_url("/$key/");
        $icon = static function ($name) use ($ui): void {
            if ($ui !== '') echo '<svg class="pera-icon" aria-hidden="true"><use href="'.esc_url($ui.'icons/symbols.svg#po-i-'.$name).'"></use></svg>';
        };
        $users = isset($apps['manage']) && current_user_can('manage_options');
        ?>
        <a class="pw-skip" href="#pw-main">Skip to content</a>
        <aside class="pera-rail pw-rail">
            <div class="pw-brand">
                <a href="<?php echo esc_url(home_url('/workspace/')); ?>"><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr(get_bloginfo('name')); ?>">Workspace</a>
                <button type="button" id="pw-toggle" aria-controls="pw-links" aria-expanded="false" hidden><?php $icon('bars'); ?> Menu</button>
            </div>
            <div id="pw-links">
                <nav class="pera-nav" aria-label="Workspace menu">
                    <span class="pw-group">Workspace</span>
                    <a href="<?php echo esc_url(home_url('/workspace/')); ?>" aria-current="page"><?php $icon('home'); ?>My workspace</a>
                    <span class="pw-group">Applications</span>
                    <?php foreach ($links as $key=>$label) : ?>
                    <a href="<?php echo esc_url($url($key)); ?>"><?php $icon($icons[$key]); echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                    <?php if ($users) : ?>
                    <a href="<?php echo esc_url(home_url('/manage/users/')); ?>"><?php $icon('users-group'); ?>Users &amp; access</a>
                    <?php endif; ?>
                </nav>
                <div class="pw-user">
                    <strong><?php echo esc_html($user->display_name); ?></strong>
                    <a href="<?php echo esc_url(wp_logout_url(home_url('/login/'))); ?>">Sign out</a>
                </div>
            </div>
        </aside>
        <main id="pw-main" class="pw-content" tabindex="-1">
            <header class="pw-head">
                <div>
                    <span class="pera-label pw-label">Staff workspace</span>
                    <h1 class="pera-title">My workspace</h1>
                    <p><?php echo esc_html($user->display_name); ?></p>
                </div>
                <div class="pw-modes" role="group" aria-label="Appearance">
                    <?php foreach (['system'=>'wp-admin','light'=>'sun','dark'=>'moon'] as $mode=>$symbol) : ?>
                    <button type="button" class="pera-btn pera-btn--ghost" data-pera-mode="<?php echo esc_attr($mode); ?>"><?php $icon($symbol); echo esc_html(ucfirst($mode)); ?></button>
                    <?php endforeach; ?>
                </div>
            </header>
            <h2 class="pera-heading">Your applications</h2>
            <div class="pera-grid pw-apps">
                <?php foreach ($links as $key=>$label) : ?>
                <a class="pera-card pw-app" href="<?php echo esc_url($url($key)); ?>">
                    <span class="pw-app-label"><?php $icon($icons[$key]); echo esc_html($label); ?></span>
                    <span aria-hidden="true">→</span>
                </a>
                <?php endforeach; ?>
                <?php if ($users) : ?>
                <a class="pera-card pw-app" href="<?php echo esc_url(home_url('/manage/users/')); ?>"><span class="pw-app-label"><?php $icon('users-group'); ?>Users &amp; access</span><span aria-hidden="true">→</span></a>
                <?php endif; ?>
            </div>
            <form method="post" class="pera-card pw-preference">
                <?php wp_nonce_field('pera_workspace'); ?>
                <label class="pera-field">After signing in
                    <select class="pera-input" name="start"><option value="">Choose automatically</option>
                    <?php foreach ($apps as $key=>$label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected(get_user_meta($user->ID,'_pera_home_'.get_current_blog_id(),true),$key); ?>>Open <?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="pera-btn pera-btn--primary">Save preference</button>
                <?php if (isset($_GET['saved'])) echo '<span role="status">Preference saved.</span>'; ?>
            </form>
        </main>
        <script src="<?php echo esc_url(plugins_url('workspace.js',__FILE__).'?v='.filemtime(__DIR__.'/workspace.js')); ?>"></script>
        <?php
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
        $workspace = $path === 'workspace';
        $ui = $workspace ? self::workspaceUi() : '';
        ?>
        <!doctype html><html lang="en" data-pera-ui<?php if ($workspace) echo ' data-pera-preference data-pera-preference-key="pera-workspace:appearance"'; ?>><head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?php echo esc_html($title.' · '.get_bloginfo('name')); ?></title>
        <?php
        if ($ui !== '') {
            wp_print_styles(['pera-ui-v1']);
            wp_print_scripts(['pera-ui-v1']);
        }
        self::styles($ui !== '');
        if ($workspace && $ui === '') :
        ?><script src="<?php echo esc_url(plugins_url('vendor/pera-ui/appearance.js',__FILE__).'?v='.filemtime(__DIR__.'/vendor/pera-ui/appearance.js')); ?>"></script><?php endif; ?>
        </head><body class="<?php echo $workspace ? 'pera-workspace-page' : 'pera-work'; ?>">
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
        <?php elseif ($workspace) : self::workspaceView($user,$apps,$logo,$ui); else : ?>
        <main><nav><a href="<?php echo esc_url(home_url('/workspace/')); ?>">My workspace</a>
        <span><?php echo esc_html($user->display_name); ?></span>
        <a href="<?php echo esc_url(wp_logout_url(home_url('/login/'))); ?>">Sign out</a></nav>
        <?php StaffSite::render(); ?></main>
        <?php endif; ?></body></html>
        <?php
        exit;
    }
}
