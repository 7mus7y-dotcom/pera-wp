<?php
/**
 * Plugin Name: Pera Identity
 * Description: Optional staff sign-in for Pera Core CRM and Website.
 * Requires PHP: 8.2
 * Version: 0.2.0
 */
namespace Pera\Identity;

defined('ABSPATH') || exit;

require_once __DIR__.'/bridge.php';
require_once __DIR__.'/provider.php';
require_once __DIR__.'/connections.php';
add_filter('allow_password_reset',static fn($allow,$id)=>get_user_meta($id,'_pera_identity_only',true) ? false : $allow,10,2);
add_filter('wp_is_application_passwords_available_for_user',static fn($allow,$user)=>get_user_meta($user->ID,'_pera_identity_only',true) ? false : $allow,10,2);
add_action('admin_menu',[Connections::class,'menu']);

add_action('pera_staff_login_choices', [Bridge::class,'choices']);
add_action('template_redirect', [Bridge::class,'route'], -400);
if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('pera-identity link', [Bridge::class,'link']);
    \WP_CLI::add_command('pera-identity unlink', [Bridge::class,'unlink']);
}
