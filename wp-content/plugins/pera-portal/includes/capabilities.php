<?php

if (!defined('ABSPATH')) {
    exit;
}

// Explicit staff grants never inherit access through CRM, including when Core is inactive.
function pera_portal_explicit_staff($user)
{
    return in_array('pera_core_staff', (array) ($user->roles ?? []), true);
}

if (!function_exists('pera_portal_user_can_access')) {
    function pera_portal_user_can_access($user_id = 0)
    {
        if (is_multisite()) {
            if ((int) $user_id > 0) {
                if (is_super_admin((int) $user_id)) {
                    return true;
                }

                $user = get_userdata((int) $user_id);
                if ($user instanceof WP_User && (
                    user_can($user, 'manage_network')
                    || user_can($user, 'manage_network_options')
                )) {
                    return true;
                }
            } else {
                if (is_super_admin()) {
                    return true;
                }

                if (current_user_can('manage_network') || current_user_can('manage_network_options')) {
                    return true;
                }
            }
        }

        $user = (int) $user_id > 0 ? get_userdata((int) $user_id) : wp_get_current_user();
        if (!$user instanceof WP_User || !$user->ID) return false;
        $cap = defined('PERA_PORTAL_ACCESS_CAP') ? PERA_PORTAL_ACCESS_CAP : 'access_pera_portal';
        if (user_can($user, 'manage_options') || user_can($user, 'access_pera_portal') || user_can($user, $cap)) {
            return true;
        }
        if (user_can($user,'pera_receive_visitors') || user_can($user,'pera_register_referrals') || user_can($user,'pera_read_performance')) return false;
        if (pera_portal_explicit_staff($user)) return false;
        // Existing Pera installations keep their CRM bridge unless explicitly isolated.
        if (defined('PERA_PORTAL_ACCESS_MODE') && PERA_PORTAL_ACCESS_MODE === 'dedicated_cap') return false;
        return function_exists('peracrm_user_can_access_crm') && peracrm_user_can_access_crm($user_id);
    }
}

if (!function_exists('pera_portal_current_user_can_access')) {
    function pera_portal_current_user_can_access()
    {
        return function_exists('pera_portal_user_can_access')
            ? (bool) pera_portal_user_can_access(0)
            : current_user_can('manage_options');
    }
}

if (!function_exists('pera_portal_current_user_can_create_quotes')) {
    function pera_portal_current_user_can_create_quotes()
    {
        if (!pera_portal_current_user_can_access()) {
            return false;
        }

        if (current_user_can('pera_call_centre') && !current_user_can('manage_options')) return false;
        return current_user_can('manage_options') || current_user_can('pera_portal_create_quotes') ||
            (!pera_portal_explicit_staff(wp_get_current_user()) && PERA_PORTAL_ACCESS_MODE === 'reuse_crm' && function_exists('peracrm_user_can_access_crm') && peracrm_user_can_access_crm(0));
    }
}

if (!function_exists('pera_portal_current_user_can_manage_quotes')) {
    function pera_portal_current_user_can_manage_quotes()
    {
        if (!pera_portal_current_user_can_access()) {
            return false;
        }

        return current_user_can('manage_options') || current_user_can('pera_portal_manage_quotes');
    }
}

if (!function_exists('pera_portal_current_user_can_revoke_quotes')) {
    function pera_portal_current_user_can_revoke_quotes()
    {
        if (!pera_portal_current_user_can_access()) {
            return false;
        }

        return current_user_can('manage_options') || current_user_can('pera_portal_revoke_quotes');
    }
}
