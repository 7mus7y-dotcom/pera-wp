<?php
namespace Pera\Core;

defined('ABSPATH') || exit;

/** Mirror the current quote helper without switching the logged-in WordPress user. */
function inspect_access(\WP_User $user): array
{
    $crm = function_exists('peracrm_user_can_access_crm') ? (bool) peracrm_user_can_access_crm($user->ID) : null;
    $portal = function_exists('pera_portal_user_can_access') ? (bool) pera_portal_user_can_access($user->ID) : null;
    $mode = defined('PERA_PORTAL_ACCESS_MODE') ? PERA_PORTAL_ACCESS_MODE : 'unknown';
    $cap = defined('PERA_PORTAL_ACCESS_CAP') ? PERA_PORTAL_ACCESS_CAP : 'access_pera_portal';
    $admin = user_can($user, 'manage_options');
    $direct = $admin || user_can($user, 'access_pera_portal') || user_can($user, $cap)
        || (is_multisite() && (is_super_admin($user->ID) || user_can($user, 'manage_network')
            || user_can($user, 'manage_network_options')));
    $entry = $portal === null ? 'unavailable' : 'no';
    $quote = function_exists('pera_portal_current_user_can_create_quotes') && $portal !== null ? 'no' : 'unavailable';
    if ($portal) {
        $entry = $direct ? 'direct/admin' : ($crm && $mode !== 'dedicated_cap' ? 'via CRM' : 'review');
        if ($quote !== 'unavailable' && ($admin || !user_can($user, 'pera_call_centre'))) {
            if ($admin || user_can($user, 'pera_portal_create_quotes')) {
                $quote = 'direct/admin';
            } elseif ($mode === 'reuse_crm' && $crm && !in_array('pera_core_staff', $user->roles, true)) {
                $quote = 'via CRM';
            }
        }
    }
    $special = [];
    foreach (['pera_receive_visitors', 'pera_register_referrals', 'pera_read_performance', 'pera_call_centre'] as $key) {
        if (user_can($user, $key)) {
            $special[] = $key;
        }
    }
    return [
        'id' => $user->ID,
        'roles' => implode(',', $user->roles),
        'dashboard_cap' => user_can($user, 'pera_access_manage_dashboard') ? 'yes' : 'no',
        'crm' => $crm === null ? 'unavailable' : ($crm ? 'yes' : 'no'),
        'portal' => $entry,
        'quote_preview' => $quote,
        'special_caps' => implode(',', $special),
    ];
}

/**
 * Show access on the current site without changing roles or logging users in.
 *
 * ## OPTIONS
 *
 * [<id>]
 * : Inspect a single site user, including a public account.
 */
function audit(array $args): void
{
    $id = isset($args[0]) ? filter_var($args[0], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
    if ($id === false) {
        \WP_CLI::error('Expected a positive user ID.');
        return;
    }
    \WP_CLI::log('Portal mode = ' . (defined('PERA_PORTAL_ACCESS_MODE') ? PERA_PORTAL_ACCESS_MODE : 'unknown'));
    $rows = [];
    $batch = 200;
    for ($offset = 0; ; $offset += $batch) {
        $query = ['number' => $batch, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC'];
        if ($id !== null) {
            $query['include'] = [$id];
        }
        $users = get_users($query);
        foreach ($users as $user) {
            $row = inspect_access($user);
            if ($id !== null || $row['dashboard_cap'] === 'yes' || $row['crm'] === 'yes'
                || $row['special_caps'] !== '' || !in_array($row['portal'], ['no', 'unavailable'], true)
                || array_intersect(['administrator', 'employee', 'manager', 'pera_core_staff'], $user->roles)
                || preg_grep('/^pera_portal_/', $user->roles)) {
                $rows[] = $row;
            }
        }
        if ($id !== null || count($users) < $batch) {
            break;
        }
    }
    if (!$rows) {
        \WP_CLI::warning('No matching site users.');
        return;
    }
    \WP_CLI\Utils\format_items('table', $rows, array_keys($rows[0]));
}
