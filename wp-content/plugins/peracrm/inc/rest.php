<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/rest/lead-intake.php';

add_action('rest_api_init', 'peracrm_register_rest_routes');

function peracrm_rest_collection_args()
{
    return [
        'page' => [
            'description' => 'Current page.',
            'type' => 'integer',
            'default' => 1,
            'minimum' => 1,
        ],
        'per_page' => [
            'description' => 'Items per page.',
            'type' => 'integer',
            'default' => 20,
            'minimum' => 1,
            'maximum' => 100,
        ],
    ];
}

function peracrm_register_rest_routes()
{
    peracrm_rest_register_lead_intake();

    register_rest_route('peracrm/v1', '/leads', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'peracrm_rest_get_leads',
        'permission_callback' => 'peracrm_rest_can_access',
        'args' => peracrm_rest_collection_args(),
    ]);

    register_rest_route('peracrm/v1', '/clients', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'peracrm_rest_get_clients',
        'permission_callback' => 'peracrm_rest_can_access',
        'args' => peracrm_rest_collection_args(),
    ]);

    register_rest_route('peracrm/v1', '/deals', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'peracrm_rest_get_deals',
        'permission_callback' => 'peracrm_rest_can_access',
        'args' => peracrm_rest_collection_args(),
    ]);

    if (function_exists('peracrm_rest_register_push_routes')) {
        peracrm_rest_register_push_routes();
    }

    if (function_exists('peracrm_rest_register_whatsapp_routes')) {
        peracrm_rest_register_whatsapp_routes();
    }

    if (function_exists('peracrm_rest_register_facebook_leads_routes')) {
        peracrm_rest_register_facebook_leads_routes();
    }
}

function peracrm_rest_can_access(WP_REST_Request $request)
{
    if (!is_user_logged_in()) {
        return new WP_Error('peracrm_forbidden', 'Authentication required.', ['status' => 401]);
    }

    $nonce = (string) $request->get_header('X-WP-Nonce');
    if ($nonce === '') {
        $nonce = (string) $request->get_param('_wpnonce');
    }

    if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) {
        return new WP_Error('peracrm_invalid_nonce', 'Invalid REST nonce.', ['status' => 403]);
    }

    if (!current_user_can('manage_options') && !current_user_can('edit_crm_clients') && !current_user_can('edit_crm_leads') && !current_user_can('edit_crm_deals')) {
        return new WP_Error('peracrm_forbidden', 'Insufficient capability.', ['status' => 403]);
    }

    return true;
}

function peracrm_rest_get_pagination(WP_REST_Request $request)
{
    $page = max(1, (int) $request->get_param('page'));
    $per_page = (int) $request->get_param('per_page');
    if ($per_page <= 0) {
        $per_page = 20;
    }
    $per_page = min(100, $per_page);

    return [$page, $per_page];
}

function peracrm_rest_get_client_ids_by_type($type, $per_page, $offset, array $scope)
{
    global $wpdb;

    return peracrm_with_target_blog(static function () use ($wpdb, $type, $per_page, $offset, $scope) {
        $posts_table = $wpdb->posts;
        $deals_table = peracrm_table('peracrm_deals');

        $completed_subquery = peracrm_deals_table_exists()
            ? "SELECT party_id, COUNT(*) AS completed_count FROM {$deals_table} WHERE stage = 'completed' GROUP BY party_id"
            : "SELECT NULL AS party_id, 0 AS completed_count WHERE 1=0";

        $relationship = peracrm_party_relationship_sql('p.ID');
        $condition = $relationship . ($type === 'clients' ? " = 'client'" : " = 'lead'");

        if ($scope['type'] === 'empty') {
            return [0, []];
        }

        $scope_sql = '';
        $scope_params = [];
        if ($scope['type'] === 'assigned') {
            $allowed_ids = array_values(array_filter(array_map('intval', $scope['ids'])));
            if (empty($allowed_ids)) {
                return [0, []];
            }
            $scope_sql = ' AND p.ID IN (' . implode(',', array_fill(0, count($allowed_ids), '%d')) . ')';
            $scope_params = $allowed_ids;
        }

        $total_sql = "SELECT COUNT(1)
            FROM {$posts_table} p
            LEFT JOIN ({$completed_subquery}) d ON d.party_id = p.ID
            WHERE p.post_type = %s
              AND p.post_status = %s
              AND {$condition}{$scope_sql}";
        $total = (int) $wpdb->get_var($wpdb->prepare($total_sql, array_merge(['crm_client', 'publish'], $scope_params)));

        $rows_sql = "SELECT p.ID AS party_id, COALESCE(d.completed_count, 0) AS completed_count
            FROM {$posts_table} p
            LEFT JOIN ({$completed_subquery}) d ON d.party_id = p.ID
            WHERE p.post_type = %s
              AND p.post_status = %s
              AND {$condition}{$scope_sql}
            ORDER BY p.post_date DESC, p.ID DESC
            LIMIT %d OFFSET %d";

        $rows = $wpdb->get_results($wpdb->prepare($rows_sql, array_merge(['crm_client', 'publish'], $scope_params, [$per_page, $offset])), ARRAY_A);

        return [$total, (array) $rows];
    });
}

function peracrm_rest_get_leads(WP_REST_Request $request)
{
    [$page, $per_page] = peracrm_rest_get_pagination($request);
    $offset = ($page - 1) * $per_page;

    $scope = peracrm_get_client_access_scope(get_current_user_id());
    [$total, $rows] = peracrm_rest_get_client_ids_by_type('leads', $per_page, $offset, $scope);

    $items = [];
    foreach ((array) $rows as $row) {
        $party_id = (int) ($row['party_id'] ?? 0);
        $post = get_post($party_id);
        if (!$post || $post->post_type !== 'crm_client' || $post->post_status !== 'publish') {
            continue;
        }

        $party = function_exists('peracrm_party_get') ? peracrm_party_get($party_id) : [];
        $items[] = [
            'id' => $party_id,
            'name' => (string) $post->post_title,
            'status' => 'lead',
            'relationship' => 'lead',
            'primary_type' => peracrm_party_primary_type($party_id),
            'role_types' => peracrm_party_role_types($party_id),
            'lead_stage' => (string) ($party['lead_pipeline_stage'] ?? 'new_enquiry'),
            'engagement_state' => (string) ($party['engagement_state'] ?? 'engaged'),
            'disposition' => (string) ($party['disposition'] ?? 'none'),
            'completed_deal_count' => isset($row['completed_count']) ? (int) $row['completed_count'] : 0,
        ];
    }

    return new WP_REST_Response([
        'items' => $items,
        'returned' => count($items),
        'page' => $page,
        'per_page' => $per_page,
        'total' => (int) $total,
    ]);
}

function peracrm_rest_get_clients(WP_REST_Request $request)
{
    [$page, $per_page] = peracrm_rest_get_pagination($request);
    $offset = ($page - 1) * $per_page;

    $scope = peracrm_get_client_access_scope(get_current_user_id());
    [$total, $rows] = peracrm_rest_get_client_ids_by_type('clients', $per_page, $offset, $scope);

    $items = [];
    foreach ((array) $rows as $row) {
        $party_id = (int) ($row['party_id'] ?? 0);
        $post = get_post($party_id);
        if (!$post || $post->post_type !== 'crm_client' || $post->post_status !== 'publish') {
            continue;
        }

        $completed_count = isset($row['completed_count']) ? (int) $row['completed_count'] : 0;

        $items[] = [
            'id' => $party_id,
            'name' => (string) $post->post_title,
            'status' => 'client',
            'relationship' => 'client',
            'primary_type' => peracrm_party_primary_type($party_id),
            'role_types' => peracrm_party_role_types($party_id),
            'completed_deal_count' => $completed_count,
        ];
    }

    return new WP_REST_Response([
        'items' => $items,
        'returned' => count($items),
        'page' => $page,
        'per_page' => $per_page,
        'total' => (int) $total,
    ]);
}

function peracrm_rest_get_deals(WP_REST_Request $request)
{
    [$page, $per_page] = peracrm_rest_get_pagination($request);

    global $wpdb;

    $offset = ($page - 1) * $per_page;

    $scope = peracrm_get_client_access_scope(get_current_user_id());
    $result = peracrm_with_target_blog(static function () use ($wpdb, $per_page, $offset, $scope) {
        $table = peracrm_table('peracrm_deals');
        if ($scope['type'] === 'empty') {
            return [0, []];
        }
        $where = '';
        $params = [];
        if ($scope['type'] === 'assigned') {
            $ids = array_values(array_filter(array_map('intval', $scope['ids'])));
            if (empty($ids)) {
                return [0, []];
            }
            $where = ' WHERE party_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
            $params = $ids;
        }
        $total_sql = "SELECT COUNT(*) FROM {$table}{$where}";
        $total = (int) ($params ? $wpdb->get_var($wpdb->prepare($total_sql, $params)) : $wpdb->get_var($total_sql));
        $sql = $wpdb->prepare(
            "SELECT id, party_id, title, stage, closed_reason, deal_value, currency, owner_user_id, updated_at FROM {$table}{$where} ORDER BY updated_at DESC LIMIT %d OFFSET %d",
            array_merge($params, [$per_page, $offset])
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);

        return [$total, $rows];
    });

    [$total, $rows] = is_array($result) ? $result : [0, []];

    $items = [];
    foreach ((array) $rows as $row) {
        $items[] = [
            'id' => (int) ($row['id'] ?? 0),
            'party_id' => (int) ($row['party_id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'stage' => function_exists('peracrm_deal_sanitize_stage') ? peracrm_deal_sanitize_stage($row['stage'] ?? '') : (string) ($row['stage'] ?? ''),
            'closed_reason' => function_exists('peracrm_deal_sanitize_closed_reason') ? peracrm_deal_sanitize_closed_reason($row['closed_reason'] ?? 'none') : 'none',
            'deal_value' => isset($row['deal_value']) ? (float) $row['deal_value'] : null,
            'currency' => (string) ($row['currency'] ?? 'USD'),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    return new WP_REST_Response([
        'items' => $items,
        'returned' => count($items),
        'page' => $page,
        'per_page' => $per_page,
        'total' => (int) $total,
    ]);
}
