<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
const FLAGS = [
    'enabled' => 'Enable API',
    'create' => 'Create drafts',
    'update' => 'Update existing listings',
    'published' => 'Allow confirmed published changes',
    'media' => 'Upload images',
];
function controls()
{
    if (!current_user_can('manage_options') || !is_ssl()) {
        wp_die('HTTPS administrator required');
    }
    check_admin_referer('ppa');
    nocache_headers();
    $op = $_POST['control'] ?? '';
    if ($op === 'download') {
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename=pera-property.json');
        readfile(ROOT . '/openapi.json');
        exit();
    }
    if ($op === 'rotate') {
        $token = bin2hex(random_bytes(32));
        save_option('ppa_hash', hash('sha256', $token));
        audit('credential rotated');
        wp_die(
            'Copy once to the private connector secret store. <code>' . esc_html($token) . '</code>',
            'Property API',
            ['response' => 200, 'back_link' => true],
        );
    }
    if ($op === 'test') {
        $ok = authentic((string) ($_POST['token'] ?? ''));
        wp_die(
            esc_html($ok ? 'Local authentication succeeded' : 'Local authentication failed'),
            'Property API',
            ['response' => 200, 'back_link' => true],
        );
    }
    if ($op === 'revoke') {
        delete_option('ppa_hash');
        audit('credential revoked');
    }
    if ($op === 'save') {
        $values = ['limit' => min(16, max(1, (int) ($_POST['limit'] ?? 8)))];
        foreach (FLAGS as $key => $_) {
            $values[$key] = isset($_POST[$key]);
        }
        save_option('ppa_settings', $values);
        audit('settings saved');
    }
    wp_safe_redirect(admin_url('options-general.php?page=pera-property-api'));
    exit();
}
function settings()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $caps = capabilities();
    echo '<div class="wrap"><h1>Pera Property API</h1><p>Identity: property-connector (isolated API principal). HTTPS only. Set X-Pera-Property-Token on the private MCP server. Rotation invalidates the previous token immediately.</p><code>' .
        esc_html(rest_url(API . '/')) .
        '</code>';
    echo '<p>' .
        esc_html(
            (get_option('ppa_hash') && !empty($caps['enabled']) ? 'Configured' : 'Disconnected') .
                ' · Last success ' .
                get_option('ppa_success', 'never') .
                ' · Last failed authentication ' .
                get_option('ppa_failure', 'never'),
        ) .
        '</p>';
    echo '<form method="post" action="' .
        esc_url(admin_url('admin-post.php')) .
        '"><input type="hidden" name="action" value="ppa">';
    wp_nonce_field('ppa');
    foreach (FLAGS as $k => $label) {
        echo '<p><label><input type="checkbox" name="' .
            esc_attr($k) .
            '" ' .
            checked(!empty($caps[$k]), true, false) .
            '> ' .
            esc_html($label) .
            '</label></p>';
    }
    echo '<label>Upload MiB <input type="number" min="1" max="16" name="limit" value="' .
        (int) ($caps['limit'] ?? 8) .
        '"> Effective ' .
        esc_html(size_format(limit())) .
        '</label><p>';
    foreach (
        [
            'save' => 'Save settings',
            'rotate' => 'Create / rotate token',
            'revoke' => 'Revoke',
            'download' => 'Download OpenAPI',
        ]
        as $k => $label
    ) {
        echo '<button class="button" name="control" value="' .
            esc_attr($k) .
            '">' .
            esc_html($label) .
            '</button> ';
    }
    echo '</p></form>';
    echo '<form method="post" action="' .
        esc_url(admin_url('admin-post.php')) .
        '"><input type="hidden" name="action" value="ppa">';
    wp_nonce_field('ppa');
    echo '<input type="password" autocomplete="off" name="token"><button class="button" name="control" value="test">Test local connection</button></form>';
    echo '<h2>Dependencies</h2><pre>' .
        esc_html(wp_json_encode(health(), JSON_PRETTY_PRINT)) .
        '</pre><h2>Recent imports, errors and audit history</h2><table class="widefat striped">';
    foreach (get_option('ppa_log', []) as $row) {
        echo '<tr><td>' . implode('</td><td>', array_map('esc_html', $row)) . '</td></tr>';
    }
    echo '</table></div>';
}
