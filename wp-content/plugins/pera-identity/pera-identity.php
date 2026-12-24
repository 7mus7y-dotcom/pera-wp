<?php
/**
 * Plugin Name: Pera Identity
 * Description: Optional staff sign-in for Pera Core CRM and Website.
 * Requires PHP: 8.2
 * Version: 0.1.0
 */
namespace Pera\Identity;

defined('ABSPATH') || exit;

require_once __DIR__.'/bridge.php';
require_once __DIR__.'/provider.php';

add_action('pera_staff_login_choices', [Bridge::class,'choices']);
add_action('template_redirect', [Bridge::class,'route'], -400);
if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('pera-identity link', [Bridge::class,'link']);
    \WP_CLI::add_command('pera-identity unlink', [Bridge::class,'unlink']);
}
