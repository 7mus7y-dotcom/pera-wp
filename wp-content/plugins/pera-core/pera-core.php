<?php
/**
 * Plugin Name: Pera Core
 * Description: Application permission previews and read-only staff access diagnostics.
 * Version: 0.1.0
 * Requires PHP: 8.0
 */

namespace Pera\Core;

defined('ABSPATH') || exit;

require_once __DIR__ . '/permissions.php';

if (defined('WP_CLI') && WP_CLI) {
    require_once __DIR__ . '/audit.php';
    \WP_CLI::add_command('pera-core audit', __NAMESPACE__ . '\\audit');
}
