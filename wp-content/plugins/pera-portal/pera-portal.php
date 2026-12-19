<?php
/**
 * Plugin Name: Pera Portal
 * Description: Internal staff portal scaffold.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('PERA_PORTAL_VERSION')) {
    define('PERA_PORTAL_VERSION', '1.0.0');
}

if (!defined('PERA_PORTAL_PATH')) {
    define('PERA_PORTAL_PATH', plugin_dir_path(__FILE__));
}

if (!defined('PERA_PORTAL_URL')) {
    define('PERA_PORTAL_URL', plugin_dir_url(__FILE__));
}

require_once PERA_PORTAL_PATH . '/includes/bootstrap.php';

register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook('pera_portal_expire_holds');
    wp_clear_scheduled_hook('pera_response_tick');
    wp_clear_scheduled_hook('pera_weekly_report');
});
