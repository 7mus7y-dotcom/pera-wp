<?php

if (!defined('ABSPATH')) {
    exit;
}

function peracrm_admin_is_crm_client_screen($hook)
{
    if (!in_array($hook, ['post.php', 'post-new.php', 'edit.php'], true)) {
        return false;
    }

    $screen = get_current_screen();
    if (!$screen) {
        return false;
    }

    return $screen->post_type === 'crm_client';
}

function peracrm_admin_enqueue_assets($hook)
{
    if (!peracrm_admin_is_crm_client_screen($hook)
        && !peracrm_admin_is_my_reminders_screen($hook)
        && !peracrm_admin_is_work_queue_screen($hook)
        && !peracrm_admin_is_pipeline_screen($hook)
        && !peracrm_admin_is_client_view_screen($hook)
        && !peracrm_admin_is_import_data_screen($hook)
        && !peracrm_admin_is_whatsapp_settings_screen($hook)
        && !peracrm_admin_is_real_whatsapp_logs_screen($hook)
    ) {
        return;
    }

    $admin_css_path = PERACRM_PATH . '/assets/admin.css';
    $version = defined('PERACRM_VERSION') ? PERACRM_VERSION : (file_exists($admin_css_path) ? filemtime($admin_css_path) : null);

    wp_enqueue_style('peracrm-admin-tokens', PERACRM_URL . '/assets/pera-admin.css', [],
        (string) filemtime(PERACRM_PATH . '/assets/pera-admin.css'));
    wp_enqueue_style(
        'peracrm-admin',
        PERACRM_URL . '/assets/admin.css',
        ['peracrm-admin-tokens'],
        (string) filemtime($admin_css_path)
    );

    if (peracrm_admin_is_whatsapp_settings_screen($hook) && peracrm_whatsapp_current_user_can_manage_target()) {
        peracrm_whatsapp_embedded_signup_enqueue_assets($version);
    }


    if (peracrm_admin_is_real_whatsapp_logs_screen($hook)) {
        peracrm_whatsapp_enqueue_logs_assets('admin', $version);
    }

}
