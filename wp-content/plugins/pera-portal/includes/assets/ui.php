<?php
defined('ABSPATH') || exit;

// The standalone distribution contains the same release, including fonts.
// Resolve at render time so WordPress plugin activation order is immaterial.
function pera_portal_uses_shared_ui(): bool
{
    return function_exists('pera_ui_enqueue') && defined('PERA_UI_VERSION')
        && version_compare(PERA_UI_VERSION, '1.1.0', '>=')
        && version_compare(PERA_UI_VERSION, '2.0.0', '<');
}

function pera_portal_ui_style(bool $register = false): void
{
    $shared = pera_portal_uses_shared_ui();
    if ($shared) {
        pera_ui_enqueue();
    }
    $file = $shared ? 'portal-ui.css' : 'identity.css';
    $args = ['pera-identity', pera_portal_get_dist_asset_url($file),
        $shared ? ['pera-ui-v1'] : [], pera_portal_get_asset_version($file)];
    if ($register) {
        wp_register_style(...$args);
    } else {
        wp_enqueue_style(...$args);
    }
}

function pera_portal_register_identity_style(): void
{
    pera_portal_ui_style(true);
}
