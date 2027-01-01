<?php
/**
 * Plugin Name: Pera Property API
 * Description: Private listing intake and reviewed property changes.
 * Version: 1.0.0
 * Requires PHP: 8.1
 * Requires at least: 6.2
 */
namespace Pera\Property;
defined('ABSPATH') || exit();
const API = 'pera-property/v1';
const VERSION = '1.0.0';
const ROOT = __DIR__;
foreach (
    [
        'access',
        'schema',
        'terms',
        'pricing',
        'records',
        'media',
        'validation',
        'recovery',
        'imports',
        'rest',
        'settings',
    ]
    as $module
) {
    require_once ROOT . "/inc/$module.php";
}
add_action('rest_api_init', __NAMESPACE__ . '\routes');
add_action('admin_menu', function () {
    add_options_page(
        'Pera Property API',
        'Pera Property API',
        'manage_options',
        'pera-property-api',
        __NAMESPACE__ . '\settings',
    );
});
add_action('admin_post_ppa', __NAMESPACE__ . '\controls');
register_activation_hook(__FILE__, function () {
    if (!wp_next_scheduled('ppa_expire')) {
        wp_schedule_event(time() + 3600, 'hourly', 'ppa_expire');
    }
});
add_action('ppa_expire', __NAMESPACE__ . '\expire');
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('ppa_expire');
    delete_option('ppa_hash');
});
