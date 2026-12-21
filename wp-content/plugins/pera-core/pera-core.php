<?php
/**
 * Plugin Name: Pera Core
 * Description: Staff access templates and read-only staff access diagnostics.
 * Version: 0.3.0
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
if (function_exists('add_action')) {
    add_action('init', [Staff::class, 'register'], 1);
    add_filter('user_has_cap', [Staff::class, 'caps'], 20, 4);
    add_filter('login_redirect', [Staff::class, 'redirect'], 110, 3);
}
