<?php
/**
 * CRM front-end routing and access control.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('pera_crm_user_can_access')) {
    function pera_crm_user_can_access(int $user_id = 0): bool
    {
        if (function_exists('peracrm_user_can_access_crm')) {
            return (bool) peracrm_user_can_access_crm($user_id);
        }

        $user = $user_id > 0 ? get_user_by('id', $user_id) : wp_get_current_user();

        if (!$user || !$user->exists()) {
            return true;
        }

        $allowed_roles = ['employee', 'manager', 'administrator'];
        $user_roles = (array) $user->roles;

        return (bool) array_intersect($allowed_roles, $user_roles);
    }
}

if (!function_exists('pera_crm_debug_log_gate')) {
    function pera_crm_debug_log_gate(string $reason, array $extra = []): void
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $request_path = wp_parse_url($request_uri, PHP_URL_PATH);
        $request_path = is_string($request_path) ? $request_path : '';
        $normalized_request_path = strtolower($request_path);
        if (0 !== strpos(trailingslashit($normalized_request_path), '/crm/')) {
            return;
        }

        $user = wp_get_current_user();

        $payload = [
            'reason' => $reason,
            'uri' => $request_uri,
            'user_id' => get_current_user_id(),
            'roles' => ($user instanceof WP_User) ? (array) $user->roles : [],
            'manage_options' => current_user_can('manage_options'),
            'peracrm_access' => current_user_can('peracrm_access'),
            'edit_crm_clients' => current_user_can('edit_crm_clients'),
            'peracrm_user_access' => function_exists('peracrm_user_can_access_crm') ? (bool) peracrm_user_can_access_crm() : null,
            'pera_crm_route_qv' => (string) get_query_var('pera_crm'),
        ];

        error_log('[pera_crm] ' . wp_json_encode(array_merge($payload, $extra)));
    }
}

if (!function_exists('pera_crm_register_route')) {
    function pera_crm_register_route(): void
    {
        $crm_route_prefix = '(?i:crm)';

        add_rewrite_rule('^' . $crm_route_prefix . '/?$', 'index.php?pera_crm=1', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/new/?$', 'index.php?pera_crm=1&pera_crm_action=new', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/client/([0-9]+)/?$', 'index.php?pera_crm=1&pera_crm_view=client&pera_crm_client_id=$matches[1]&client_id=$matches[1]', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/clients/?$', 'index.php?pera_crm=1&pera_crm_view=leads&paged=1', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/clients/page/([0-9]+)/?$', 'index.php?pera_crm=1&pera_crm_view=leads&paged=$matches[1]', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/leads/?$', 'index.php?pera_crm=1&pera_crm_view=leads&paged=1', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/leads/page/([0-9]+)/?$', 'index.php?pera_crm=1&pera_crm_view=leads&paged=$matches[1]', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/tasks/?$', 'index.php?pera_crm=1&pera_crm_view=tasks', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/appointments/?$', 'index.php?pera_crm=1&pera_crm_view=appointments', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/pipeline/?$', 'index.php?pera_crm=1&pera_crm_view=pipeline', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/performance/?$', 'index.php?pera_crm=1&pera_crm_view=performance', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/whatsapp-logs/?$', 'index.php?pera_crm=1&pera_crm_view=whatsapp_logs', 'top');
        add_rewrite_rule('^' . $crm_route_prefix . '/email-logs/?$', 'index.php?pera_crm=1&pera_crm_view=email_logs', 'top');

        // The lifecycle calls this registrar before flushing on fresh activation.
        if (function_exists('peracrm_campaign_drafts_register_routes')) {
            peracrm_campaign_drafts_register_routes();
        }
        if (function_exists('peracrm_campaign_recipient_withdrawal_register_routes')) {
            peracrm_campaign_recipient_withdrawal_register_routes();
        }
    }
}
add_action('init', 'pera_crm_register_route');

if (!function_exists('pera_crm_router_hooks_registered')) {
    function pera_crm_router_hooks_registered(): bool
    {
        return !empty($GLOBALS['pera_crm_router_hooks_registered']);
    }
}

if (!function_exists('pera_is_crm_route')) {
    function pera_is_crm_route(): bool
    {
        return '1' === (string) get_query_var('pera_crm');
    }
}

if (!function_exists('peracrm_is_crm_overview_route')) {
    /**
     * Determine whether the current CRM request is the overview dashboard route.
     */
    function peracrm_is_crm_overview_route(): bool
    {
        if (!pera_is_crm_route()) {
            return false;
        }

        $action = sanitize_key((string) get_query_var('pera_crm_action', ''));
        $view = sanitize_key((string) get_query_var('pera_crm_view', ''));

        if ($action !== '') {
            return false;
        }

        return $view === '' || $view === 'overview';
    }
}

if (!function_exists('pera_crm_register_query_var')) {
    function pera_crm_register_query_var(array $vars): array
    {
        $vars[] = 'pera_crm';
        $vars[] = 'pera_crm_action';
        $vars[] = 'pera_crm_view';
        $vars[] = 'pera_crm_client_id';
        $vars[] = 'client_id';
        $vars[] = 'crm_error';
        $vars[] = 'crm_notice';
        return $vars;
    }
}
add_filter('query_vars', 'pera_crm_register_query_var');
$GLOBALS['pera_crm_router_hooks_registered'] = true;

if (!function_exists('pera_crm_build_create_lead_redirect_url')) {
    function pera_crm_build_create_lead_redirect_url(string $error_code): string
    {
        $phone = function_exists('peracrm_phone_canonical_from_source')
            ? peracrm_phone_canonical_from_source($_POST, 'peracrm_phone_country', 'peracrm_phone_national', 'peracrm_phone')
            : (isset($_POST['peracrm_phone']) ? preg_replace('/[^0-9+]/', '', sanitize_text_field(wp_unslash((string) $_POST['peracrm_phone']))) : '');

        if ($phone === '' && isset($_POST['phone'])) {
            $phone = preg_replace('/[^0-9+]/', '', sanitize_text_field(wp_unslash((string) $_POST['phone'])));
        }

        $fields = [
            'first_name' => isset($_POST['first_name']) ? sanitize_text_field(wp_unslash((string) $_POST['first_name'])) : '',
            'last_name' => isset($_POST['last_name']) ? sanitize_text_field(wp_unslash((string) $_POST['last_name'])) : '',
            'email' => isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '',
            'phone' => $phone,
            'source' => isset($_POST['source']) ? sanitize_key(wp_unslash((string) $_POST['source'])) : '',
            'notes' => isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '',
        ];

        $args = ['crm_error' => $error_code] + array_filter(
            $fields,
            static function ($value): bool {
                return (string) $value !== '';
            }
        );

        return add_query_arg($args, home_url('/crm/new/'));
    }
}

if (!function_exists('pera_crm_build_duplicate_lead_redirect_url')) {
    function pera_crm_build_duplicate_lead_redirect_url(int $existing_client_id): string
    {
        $existing_client_id = max(0, $existing_client_id);
        $args = [
            'crm_error' => 'duplicate_email',
            'existing_client_id' => $existing_client_id,
        ];

        return add_query_arg($args, pera_crm_build_create_lead_redirect_url('duplicate_email'));
    }
}

if (!function_exists('pera_crm_get_client_view_url')) {
    function pera_crm_get_client_view_url(int $client_id, array $args = []): string
    {
        $client_id = max(0, $client_id);
        $client_url = home_url('/crm/client/' . $client_id . '/');

        if (empty($args)) {
            return $client_url;
        }

        return add_query_arg($args, $client_url);
    }
}

if (!function_exists('pera_crm_set_flash_message')) {
    function pera_crm_set_flash_message(string $message, string $type = 'info'): void
    {
        $user_id = get_current_user_id();
        if ($user_id <= 0) {
            return;
        }

        set_transient(
            'pera_crm_flash_' . $user_id,
            [
                'message' => sanitize_text_field($message),
                'type' => sanitize_key($type),
            ],
            2 * MINUTE_IN_SECONDS
        );
    }
}

if (!function_exists('pera_crm_handle_new_lead')) {
    function pera_crm_handle_new_lead(): void
    {
        if (!pera_is_crm_route()) {
            return;
        }

        if ('new' !== sanitize_key((string) get_query_var('pera_crm_action', ''))) {
            return;
        }

        if ('POST' !== strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            return;
        }

        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url('/crm/new/')));
            exit;
        }

        $mu_can_access = function_exists('peracrm_user_can_access_crm') ? (bool) peracrm_user_can_access_crm() : true;
        if (!pera_crm_user_can_access() || !$mu_can_access || !current_user_can('edit_crm_clients')) {
            wp_die(esc_html__('You are not allowed to create CRM leads.', 'peracrm'), 'Forbidden', ['response' => 403]);
        }

        $nonce = isset($_POST['pera_crm_create_lead_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['pera_crm_create_lead_nonce'])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'pera_crm_create_lead')) {
            wp_safe_redirect(pera_crm_build_create_lead_redirect_url('invalid_nonce'));
            exit;
        }

        $first_name = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash((string) $_POST['first_name'])) : '';
        $last_name = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash((string) $_POST['last_name'])) : '';
        $email = isset($_POST['email']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['email']))) : '';
        $phone = function_exists('peracrm_phone_canonical_from_source')
            ? peracrm_phone_canonical_from_source($_POST, 'peracrm_phone_country', 'peracrm_phone_national', 'peracrm_phone')
            : (isset($_POST['peracrm_phone']) ? preg_replace('/[^0-9+]/', '', sanitize_text_field(wp_unslash((string) $_POST['peracrm_phone']))) : '');

        if ($phone === '' && isset($_POST['phone'])) {
            $phone = preg_replace('/[^0-9+]/', '', sanitize_text_field(wp_unslash((string) $_POST['phone'])));
        }

        $_POST['peracrm_phone'] = $phone;
        $_POST['phone'] = $phone;
        $source = isset($_POST['source']) ? sanitize_key(wp_unslash((string) $_POST['source'])) : '';
        $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '';
        $allowed_sources = function_exists('peracrm_source_options')
            ? array_keys((array) peracrm_source_options())
            : ['meta_ads', 'instagram_dm', 'whatsapp_dm', 'email', 'website', 'referral', 'other'];

        if ($first_name === '' || $last_name === '' || $source === '') {
            wp_safe_redirect(pera_crm_build_create_lead_redirect_url('missing_required'));
            exit;
        }

        if ($email !== '' && !is_email($email)) {
            wp_safe_redirect(pera_crm_build_create_lead_redirect_url('invalid_email'));
            exit;
        }

        $email = sanitize_email($email);

        if (!in_array($source, $allowed_sources, true)) {
            wp_safe_redirect(pera_crm_build_create_lead_redirect_url('invalid_source'));
            exit;
        }

        if ($email !== '') {
            $existing_client_id = 0;
            if (function_exists('peracrm_find_existing_client_id_by_email')) {
                $existing_client_id = (int) peracrm_find_existing_client_id_by_email($email);
            }

            if ($existing_client_id <= 0) {
                $existing = get_posts([
                    'post_type' => 'crm_client',
                    'post_status' => 'any',
                    'posts_per_page' => 1,
                    'fields' => 'ids',
                    'meta_query' => [
                        'relation' => 'OR',
                        ['key' => '_peracrm_email', 'value' => $email],
                        ['key' => 'crm_primary_email', 'value' => $email],
                    ],
                ]);

                if (!empty($existing)) {
                    $existing_client_id = (int) $existing[0];
                }
            }

            if ($existing_client_id > 0) {
                wp_safe_redirect(pera_crm_build_duplicate_lead_redirect_url($existing_client_id));
                exit;
            }
        }

        $phone_matches = peracrm_phone_match_ids($phone);
        if ($phone_matches) {
            $url = pera_crm_build_duplicate_lead_redirect_url(count($phone_matches) === 1 ? $phone_matches[0] : 0);
            wp_safe_redirect(add_query_arg('crm_error', 'duplicate_phone', $url));
            exit;
        }

        $lead_title = trim($first_name . ' ' . $last_name);
        if ($lead_title === '') {
            $lead_title = $email !== '' ? $email : __('Untitled client', 'peracrm');
        }
        $current_user = get_current_user_id();
        $post_id = wp_insert_post([
            'post_type' => 'crm_client',
            'post_status' => 'publish',
            'post_title' => $lead_title,
            'post_author' => $current_user,
        ], true);

        if (is_wp_error($post_id) || (int) $post_id <= 0) {
            wp_safe_redirect(pera_crm_build_create_lead_redirect_url('create_failed'));
            exit;
        }

        $post_id = (int) $post_id;
        update_post_meta($post_id, 'crm_first_name', $first_name);
        update_post_meta($post_id, 'crm_last_name', $last_name);
        update_post_meta($post_id, 'crm_source', $source);

        if (function_exists('peracrm_sync_client_contact_meta')) {
            peracrm_sync_client_contact_meta($post_id, $email, $phone);
        } else {
            if ($email !== '') {
                update_post_meta($post_id, '_peracrm_email', $email);
            }
            if ($phone !== '') {
                update_post_meta($post_id, '_peracrm_phone', $phone);
            }
        }

        update_post_meta($post_id, '_peracrm_owner_user_id', $current_user);
        update_post_meta($post_id, 'assigned_advisor_user_id', $current_user);
        update_post_meta($post_id, 'crm_assigned_advisor', $current_user);

        if (function_exists('peracrm_party_upsert_status')) {
            peracrm_party_upsert_status($post_id, [
                'lead_pipeline_stage' => 'new_enquiry',
                'engagement_state' => 'enquiry',
                'disposition' => 'none',
                'lead_stage_updated_at' => function_exists('peracrm_now_mysql') ? peracrm_now_mysql() : current_time('mysql'),
            ]);
        }

        if ($notes !== '') {
            if (function_exists('peracrm_note_add')) {
                peracrm_note_add($post_id, $current_user, $notes);
            } elseif (function_exists('peracrm_notes_create')) {
                peracrm_notes_create($post_id, $current_user, $notes, 'internal');
            } elseif (function_exists('peracrm_log_event')) {
                peracrm_log_event($post_id, 'note_added', ['note' => $notes]);
            }
        }

        wp_safe_redirect(home_url('/crm/client/' . $post_id . '/'));
        exit;
    }
}
add_action('template_redirect', 'pera_crm_handle_new_lead');

if (!function_exists('pera_crm_gate_or_redirect')) {
    function pera_crm_gate_or_redirect(): void
    {
        if (!is_user_logged_in()) {
            $requested_url = is_ssl() ? 'https://' : 'http://';
            $requested_url .= isset($_SERVER['HTTP_HOST']) ? wp_unslash($_SERVER['HTTP_HOST']) : '';
            $requested_url .= isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';

            wp_safe_redirect(wp_login_url($requested_url));
            exit;
        }

        if (!pera_crm_user_can_access()) {
            pera_crm_debug_log_gate('gate_denied');
            wp_die(esc_html__('You are not allowed to access this page.', 'peracrm'), 'Forbidden', ['response' => 403]);
        }
    }
}

// Sign in before CRM screens run their own permission checks at priority 1.
add_action('template_redirect', static function (): void {
    if (pera_is_crm_route() && !is_user_logged_in()) {
        pera_crm_gate_or_redirect();
    }
}, 0);

if (!function_exists('peracrm_frontend_resolve_crm_template')) {
    function peracrm_frontend_resolve_crm_template(string $action, string $view): string
    {
        if ($action === 'new') {
            return peracrm_frontend_view_path('pages/crm-new.php');
        }

        if ($view === 'campaigns') {
            return peracrm_frontend_view_path('pages/crm-campaigns.php');
        }

        if ($view === 'subscribers') {
            return peracrm_frontend_view_path('pages/crm-subscribers.php');
        }

        if ($view === 'client') {
            return peracrm_frontend_view_path('pages/crm-client.php');
        }

        if ($view === 'appointments') {
            return peracrm_frontend_view_path('pages/crm-appointments.php');
        }

        if ($view === 'pipeline') {
            return peracrm_frontend_view_path('pages/crm-pipeline.php');
        }

        if ($view === 'performance') {
            return peracrm_frontend_view_path('pages/crm-performance.php');
        }

        if ($view === 'whatsapp_logs' || $view === 'email_logs') {
            return peracrm_frontend_view_path('pages/crm-logs.php');
        }

        return peracrm_frontend_view_path('pages/crm-overview.php');
    }
}

if (!function_exists('pera_crm_maybe_load_template')) {
    function pera_crm_maybe_load_template(string $template): string
    {
        if (is_admin()) {
            return $template;
        }

        if (!pera_is_crm_route()) {
            $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
            $request_path = wp_parse_url($request_uri, PHP_URL_PATH);
            $request_path = is_string($request_path) ? $request_path : '';
            $normalized_request_path = strtolower($request_path);
            if (0 === strpos(trailingslashit($normalized_request_path), '/crm/')) {
                pera_crm_debug_log_gate('rewrite_or_query_var_miss');
            }
            return $template;
        }

        pera_crm_gate_or_redirect();
        $action = sanitize_key((string) get_query_var('pera_crm_action', ''));
        $view = sanitize_key((string) get_query_var('pera_crm_view', 'overview'));
        $crm_template = peracrm_frontend_resolve_crm_template($action, $view);

        if ($crm_template !== '' && file_exists($crm_template)) {
            $campaign_status = $view === 'campaigns' ? (int) ($GLOBALS['peracrm_campaign_form']['http_status'] ?? 200) : 200;
            status_header(in_array($campaign_status, [409, 422], true) ? $campaign_status : 200);
            return $crm_template;
        }

        return $template;
    }
}
add_filter('template_include', 'pera_crm_maybe_load_template', 30);

if (!function_exists('pera_crm_get_client_detail_document_title')) {
    function pera_crm_get_client_detail_document_title(): string
    {
        if (is_admin() || !pera_is_crm_route()) {
            return '';
        }

        if ('client' !== sanitize_key((string) get_query_var('pera_crm_view', ''))) {
            return '';
        }

        $client_id = function_exists('pera_crm_client_view_get_client_id')
            ? pera_crm_client_view_get_client_id()
            : (int) get_query_var('pera_crm_client_id', 0);

        if ($client_id <= 0) {
            return '';
        }

        if (!function_exists('peracrm_user_can_access_client') || !function_exists('peracrm_with_target_blog')) {
            return '';
        }

        return (string) peracrm_with_target_blog(static function () use ($client_id): string {
            // This runs before the body template gate. Authorize in the same
            // target-blog context used for every subsequent metadata read.
            if (!peracrm_user_can_access_client(get_current_user_id(), $client_id)) {
                return '';
            }

            $client_name = trim(wp_strip_all_tags((string) get_the_title($client_id)));
            if ($client_name === '') {
                $client_name = 'Client #' . $client_id;
            }

            $raw_client_type = trim((string) get_post_meta($client_id, '_peracrm_client_type', true));
            if ($raw_client_type === '') {
                $raw_client_type = trim((string) get_post_meta($client_id, 'peracrm_client_type', true));
            }

            $client_type = '';
            if ($raw_client_type !== '') {
                $client_type_options = function_exists('peracrm_client_type_options') ? (array) peracrm_client_type_options() : [];
                if (isset($client_type_options[$raw_client_type])) {
                    $client_type = trim((string) $client_type_options[$raw_client_type]);
                } else {
                    $normalized = str_replace(['_', '-'], ' ', $raw_client_type);
                    $client_type = ($normalized !== '' && strtolower($normalized) === $normalized) ? ucwords($normalized) : $normalized;
                    $client_type = trim(wp_strip_all_tags($client_type));
                }
            }

            if ($client_type === '') {
                return $client_name;
            }

            return $client_name . ' - ' . $client_type;
        });
    }
}
/**
 * Browser tab titles for plugin-owned CRM routes only.
 * Keep the existing permission-checked client name lookup.
 */
if (!function_exists('pera_crm_get_route_document_title')) {
    function pera_crm_get_route_document_title(): string
    {
        if (is_admin() || !pera_is_crm_route()) {
            return '';
        }

        $action = sanitize_key((string) get_query_var('pera_crm_action', ''));
        $view = sanitize_key((string) get_query_var('pera_crm_view', 'overview'));

        if ($action === 'new') {
            $label = __('New Client', 'peracrm');
        } elseif ($view === 'client') {
            $name = pera_crm_get_client_detail_document_title();
            $label = $name !== '' ? $name : __('Client', 'peracrm');
        } else {
            $labels = [
                'overview'      => __('Overview', 'peracrm'),
                'leads'         => __('Clients', 'peracrm'),
                'tasks'         => __('Tasks', 'peracrm'),
                'appointments'  => __('Appointments', 'peracrm'),
                'pipeline'      => __('Pipeline', 'peracrm'),
                'performance'   => __('Performance', 'peracrm'),
                'whatsapp_logs' => __('WhatsApp Logs', 'peracrm'),
                'email_logs'    => __('Email Logs', 'peracrm'),
                'campaigns'     => __('Campaigns', 'peracrm'),
                'subscribers'   => __('Subscribers', 'peracrm'),
            ];
            $label = $labels[$view] ?? __('Overview', 'peracrm');

            if ($view === 'campaigns') {
                $screen = sanitize_key((string) get_query_var('peracrm_campaign_screen', ''));
                $campaign_screens = [
                    'new'           => __('New Campaign', 'peracrm'),
                    'configuration' => __('Campaign Settings', 'peracrm'),
                    'queue'         => __('Campaign Queue', 'peracrm'),
                ];
                if (isset($campaign_screens[$screen])) {
                    $label = $campaign_screens[$screen];
                } elseif (absint(get_query_var('peracrm_campaign_id', 0)) > 0) {
                    $label = __('Edit Campaign', 'peracrm');
                }
            }
        }

        return $label . ' | PeraCRM';
    }
}

if (!function_exists('pera_crm_filter_client_document_title')) {
    function pera_crm_filter_client_document_title(string $title): string
    {
        $crm_title = pera_crm_get_route_document_title();
        return $crm_title !== '' ? $crm_title : $title;
    }
}
add_filter('pre_get_document_title', 'pera_crm_filter_client_document_title', 999);

if (!function_exists('pera_crm_filter_client_document_title_parts')) {
    function pera_crm_filter_client_document_title_parts(array $parts): array
    {
        $crm_title = pera_crm_get_route_document_title();
        if ($crm_title !== '') {
            // Set only the title component; retain non-CRM SEO filters untouched.
            $parts['title'] = $crm_title;
            unset($parts['site'], $parts['tagline']);
        }
        return $parts;
    }
}
add_filter('document_title_parts', 'pera_crm_filter_client_document_title_parts', 999);

if (!function_exists('pera_crm_add_body_class')) {
    function pera_crm_add_body_class(array $classes): array
    {
        if (pera_is_crm_route()) {
            $classes[] = 'crm-route';
        }

        return $classes;
    }
}
add_filter('body_class', 'pera_crm_add_body_class');

if (!function_exists('peracrm_rewrite_version')) {
    function peracrm_rewrite_version(): string
    {
        return 'peracrm-' . PERACRM_VERSION . '-crm-routes-v7';
    }
}

if (!function_exists('pera_crm_maybe_flush_rewrite_rules')) {
    function pera_crm_maybe_flush_rewrite_rules(): void
    {
        $option_key = 'peracrm_rewrite_version';
        $current_version = peracrm_rewrite_version();
        $saved_version = (string) get_option($option_key, '');

        if ($saved_version === $current_version) {
            return;
        }

        pera_crm_register_route();
        flush_rewrite_rules(false);
        update_option($option_key, $current_version, false);
    }
}
add_action('init', 'pera_crm_maybe_flush_rewrite_rules', 99);

if (!function_exists('pera_crm_rewrite_notice')) {
    function pera_crm_rewrite_notice(): void
    {
        if (!current_user_can('manage_options') || !is_admin()) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || 'options-permalink' !== $screen->id) {
            return;
        }

        echo '<div class="notice notice-info"><p>';
        echo esc_html__('PeraCRM manages /crm/* rewrites automatically by version. If routes fail after deploy, save Permalinks or run wp rewrite flush --hard.', 'peracrm');
        echo '</p></div>';
    }
}
add_action('admin_notices', 'pera_crm_rewrite_notice');

if (!function_exists('pera_crm_nav_theme_location')) {
    function pera_crm_nav_theme_location(): string
    {
        return (string) apply_filters('peracrm_frontend_nav_theme_location', 'main_menu_v1');
    }
}

if (!function_exists('pera_crm_add_header_nav_item')) {
    function pera_crm_add_header_nav_item(string $items, $args): string
    {
        $menu_location = pera_crm_nav_theme_location();

        if ($menu_location === '' || empty($args->theme_location) || $menu_location !== $args->theme_location) {
            return $items;
        }

        if (!is_user_logged_in() || !pera_crm_user_can_access()) {
            return $items;
        }

        $icon = '';
        if (!empty($args->pera_crm_icon_url)) {
            $icon = sprintf(
                '<svg class="offcanvas-menu__icon" aria-hidden="true" focusable="false"><use href="%s"></use></svg>',
                esc_url($args->pera_crm_icon_url)
            );
        }

        $items .= sprintf(
            '<li class="menu-item menu-item-crm"><a href="%s">%s%s</a></li>',
            esc_url(home_url('/crm/')),
            $icon,
            esc_html__('CRM', 'peracrm')
        );

        return $items;
    }
}
add_filter('wp_nav_menu_items', 'pera_crm_add_header_nav_item', 20, 2);
