<?php
/**
 * Plugin Name: Pera Core
 * Description: Staff sign-in, workspace, permission templates, application access and diagnostics.
 * Version: 0.4.0
 * Requires PHP: 8.0
 */

namespace Pera\Core;

defined('ABSPATH') || exit;

require_once __DIR__ . '/permissions.php';

if (defined('WP_CLI') && WP_CLI) {
    require_once __DIR__ . '/audit.php';
    \WP_CLI::add_command('pera-core audit', __NAMESPACE__ . '\\audit');
}
require_once __DIR__ . '/access-plans.php';

require_once __DIR__ . '/staff.php';
require_once __DIR__ . '/identity-session.php';
require_once __DIR__ . '/policy.php';
require_once __DIR__ . '/workspace.php';
require_once __DIR__ . '/staff-site.php';
if (function_exists('add_action')) {
    add_action('auth_cookie_valid', [IdentitySession::class, 'capture'], 1, 2);
    add_filter('determine_current_user', [IdentitySession::class, 'validate'], PHP_INT_MAX);
    add_action('wp_login', [Staff::class, 'login'], 10, 2);
    add_filter('wp_authenticate_user', [Staff::class,'authenticate'], 20);
    add_filter('pera_office_login_target',static fn($unused,$url)=>Workspace::loginUrl('', $url, false), 10, 2);
    add_action('template_redirect', [Workspace::class, 'route'], -250);
    add_filter('login_url', [Workspace::class, 'loginUrl'], 10, 3);
    add_action('wp_footer', [Workspace::class, 'switcher']);
    add_action('pera_manage_footer', [Workspace::class, 'switcher']);

    add_action('template_redirect', [Policy::class, 'guardPages'], -300);
    add_action('admin_init', [Policy::class, 'guardAction'], -100);
    add_filter('rest_request_before_callbacks', [Policy::class, 'rest'], 10, 3);
    add_filter('pera_portal_staff_pages', [Policy::class, 'pages']);
    add_filter('pera_portal_staff_building', static function ($allowed, $id) {
        $r = Policy::current();
        return $allowed && ($r === null || (Policy::allows($r,'portal.inventory.view') && Policy::building($r, (int)$id)));
    }, 10, 2);
    add_filter('pera_staff_action', static fn($allowed,$key)=>$allowed && Policy::permitted($key),10,2);
    add_action('init', [Staff::class, 'register'], 1);
    add_filter('user_has_cap', [Staff::class, 'caps'], 20, 4);
    add_filter('login_redirect', [Staff::class, 'redirect'], 110, 3);
}
