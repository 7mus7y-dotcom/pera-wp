<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('peracrm_header_search_user_can_access')) {
    function peracrm_header_search_user_can_access(): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }

        if (function_exists('pera_crm_user_can_access') && pera_crm_user_can_access()) {
            return true;
        }

        if (function_exists('peracrm_user_can_access_crm') && peracrm_user_can_access_crm()) {
            return true;
        }

        return current_user_can('manage_options')
            || current_user_can('edit_crm_clients')
            || current_user_can('edit_crm_leads')
            || current_user_can('edit_crm_deals');
    }
}

if (!function_exists('peracrm_header_search_scope_client_ids')) {
    /**
     * Resolve the client scope for the active CRM view.
     *
     * Managers/admins keep full scope unless they are impersonating a scoped CRM user.
     * Employees and impersonated scoped views are limited to allowed client IDs.
     *
     * @return int[]|null Null means full scope; array means restrict to those IDs.
     */
    function peracrm_header_search_scope_client_ids(): ?array
    {
        $real_user_id = get_current_user_id();
        $effective_user_id = function_exists('peracrm_get_effective_crm_user_id') ? peracrm_get_effective_crm_user_id() : $real_user_id;
        $is_impersonating = function_exists('peracrm_is_impersonating_crm_user') && peracrm_is_impersonating_crm_user();
        if (function_exists('peracrm_get_client_access_scope')) {
            $scope = peracrm_get_client_access_scope((int) $effective_user_id);
            return $scope['type'] === 'full' && !$is_impersonating ? null : (array) $scope['ids'];
        }

        $allowed_ids = apply_filters('peracrm_allowed_client_ids_for_user', null, (int) $effective_user_id);
        return is_array($allowed_ids) ? array_values(array_unique(array_filter(array_map('absint', $allowed_ids)))) : [];
    }
}

if (!function_exists('peracrm_header_search_first_meta_value')) {
    function peracrm_header_search_first_meta_value(int $post_id, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) get_post_meta($post_id, (string) $key, true));
            if ('' !== $value) {
                return wp_strip_all_tags($value);
            }
        }

        return '';
    }
}

if (!function_exists('peracrm_header_search_label_from_key')) {
    function peracrm_header_search_label_from_key(string $key, array $labels): string
    {
        $key = sanitize_key($key);
        if ('' === $key) {
            return '';
        }

        if (isset($labels[$key])) {
            return wp_strip_all_tags((string) $labels[$key]);
        }

        return ucwords(str_replace(['_', '-'], ' ', $key));
    }
}

if (!function_exists('peracrm_header_search_note_matching_client_ids')) {
    /**
     * Return accessible CRM clients with an internal note matching the search term.
     *
     * @return int[]
     */
    function peracrm_header_search_note_matching_client_ids(string $term, ?int $limit = null): array
    {
        global $wpdb;

        $term = trim(wp_strip_all_tags($term));
        if (strlen($term) < 2 || !function_exists('peracrm_notes_table_exists')) {
            return [];
        }

        $scoped_ids = peracrm_header_search_scope_client_ids();
        if (is_array($scoped_ids) && empty($scoped_ids)) {
            return [];
        }

        $statuses = ['publish', 'private', 'draft', 'pending', 'future'];
        $status_placeholders = implode(',', array_fill(0, count($statuses), '%s'));
        $params = $statuses;
        $params[] = '%' . $wpdb->esc_like($term) . '%';
        $visibility_sql = '';
        if (peracrm_notes_table_exists() && function_exists('peracrm_notes_table_has_visibility_column') && peracrm_notes_table_has_visibility_column()) {
            $visibility_sql = ' AND n.visibility = %s';
            $params[] = 'internal';
        }

        $scope_sql = '';
        if (is_array($scoped_ids)) {
            $scope_sql = ' AND p.ID IN (' . implode(',', array_fill(0, count($scoped_ids), '%d')) . ')';
            $params = array_merge($params, $scoped_ids);
        }

        $limit_sql = '';
        if (null !== $limit) {
            $limit_sql = ' LIMIT %d';
            $params[] = max(1, absint($limit));
        }

        if (peracrm_notes_table_exists()) {
            $table = peracrm_table('crm_notes');
            $sql = "
                SELECT n.client_id
                FROM {$table} n
                INNER JOIN {$wpdb->posts} p ON p.ID = n.client_id
                WHERE p.post_type = 'crm_client'
                    AND p.post_status IN ({$status_placeholders})
                    AND n.note_body LIKE %s
                    {$visibility_sql}
                    {$scope_sql}
                GROUP BY n.client_id
                ORDER BY MAX(n.created_at) DESC, MAX(n.id) DESC
                {$limit_sql}
            ";

            $note_ids = (array) $wpdb->get_col($wpdb->prepare($sql, $params));
            return array_values(array_unique(array_filter(array_map('absint', $note_ids))));
        }

        $meta_params = $statuses;
        $meta_params[] = '_peracrm_notes_fallback';
        $meta_params[] = '%' . $wpdb->esc_like($term) . '%';
        $meta_scope_sql = '';
        if (is_array($scoped_ids)) {
            $meta_scope_sql = ' AND p.ID IN (' . implode(',', array_fill(0, count($scoped_ids), '%d')) . ')';
            $meta_params = array_merge($meta_params, $scoped_ids);
        }
        $candidate_sql = "
            SELECT DISTINCT p.ID
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
            WHERE p.post_type = 'crm_client'
                AND p.post_status IN ({$status_placeholders})
                AND pm.meta_key = %s
                AND pm.meta_value LIKE %s
                {$meta_scope_sql}
            ORDER BY p.post_modified DESC, p.ID DESC
        ";
        $candidate_results = (array) $wpdb->get_col($wpdb->prepare($candidate_sql, $meta_params));
        $candidate_ids = array_values(array_filter(array_map('absint', $candidate_results)));
        $matched = [];
        foreach ($candidate_ids as $client_id) {
            foreach ((array) peracrm_notes_fallback_get($client_id) as $note) {
                $body = (string) ($note['note_body'] ?? '');
                if ('' !== $body && false !== stripos($body, $term)) {
                    $matched[] = [
                        'client_id' => (int) $client_id,
                        'created_at' => (string) ($note['created_at'] ?? ''),
                    ];
                    break;
                }
            }
        }

        usort($matched, static function ($left, $right) {
            $date_order = strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
            return 0 !== $date_order ? $date_order : ((int) $right['client_id'] <=> (int) $left['client_id']);
        });

        $ids = array_values(array_unique(array_map(static function ($row) {
            return (int) $row['client_id'];
        }, $matched)));

        return null === $limit ? $ids : array_slice($ids, 0, max(1, absint($limit)));
    }
}

if (!function_exists('peracrm_header_search_note_previews')) {
    /**
     * Return the newest matching internal-note preview for each supplied client.
     *
     * @param int[] $client_ids
     * @return array<int,string>
     */
    function peracrm_header_search_note_previews(string $term, array $client_ids): array
    {
        global $wpdb;

        $term = trim(wp_strip_all_tags($term));
        $client_ids = array_values(array_unique(array_filter(array_map('absint', $client_ids))));
        if (strlen($term) < 2 || empty($client_ids) || !function_exists('peracrm_notes_table_exists')) {
            return [];
        }

        $previews = [];
        if (peracrm_notes_table_exists()) {
            $table = peracrm_table('crm_notes');
            $id_placeholders = implode(',', array_fill(0, count($client_ids), '%d'));
            $params = $client_ids;
            $params[] = '%' . $wpdb->esc_like($term) . '%';
            $visibility_sql = '';
            if (function_exists('peracrm_notes_table_has_visibility_column') && peracrm_notes_table_has_visibility_column()) {
                $visibility_sql = ' AND visibility = %s';
                $params[] = 'internal';
            }
            $sql = "
                SELECT n.client_id, n.note_body
                FROM {$table} n
                INNER JOIN (
                    SELECT client_id, MAX(id) AS note_id
                    FROM {$table}
                    WHERE client_id IN ({$id_placeholders})
                        AND note_body LIKE %s
                        {$visibility_sql}
                    GROUP BY client_id
                ) latest ON latest.note_id = n.id
            ";
            $rows = (array) $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            foreach ($rows as $row) {
                $previews[(int) $row['client_id']] = (string) $row['note_body'];
            }
        } else {
            foreach ($client_ids as $client_id) {
                foreach ((array) peracrm_notes_fallback_get($client_id) as $note) {
                    $body = (string) ($note['note_body'] ?? '');
                    if ('' !== $body && false !== stripos($body, $term)) {
                        $previews[$client_id] = $body;
                        break;
                    }
                }
            }
        }

        foreach ($previews as $client_id => $body) {
            $body = trim((string) preg_replace('/\\s+/u', ' ', wp_strip_all_tags((string) $body)));
            $previews[$client_id] = function_exists('wp_html_excerpt')
                ? wp_html_excerpt($body, 220, '…')
                : substr($body, 0, 220);
        }

        return $previews;
    }
}

/**
 * Parse a full positive record ID without treating phone fragments or oversized
 * numbers as an ID. Both plain numbers and #numbers are accepted.
 */
function peracrm_search_record_id(string $term): int
{
    $term = trim($term);
    if (!preg_match('/^#?([0-9]+)$/D', $term, $matches)) {
        return 0;
    }
    $digits = ltrim($matches[1], '0');
    $id = (int) $digits;
    return $id > 0 && (string) $id === $digits ? $id : 0;
}

/** The #number form asks for a record ID only, never title, contact or notes. */
function peracrm_search_is_id_only(string $term): bool
{
    return (bool) preg_match('/^#[0-9]+$/D', trim($term));
}

/**
 * Apply the list search only to already authorized, already filtered IDs.
 * Prioritize an exact ID while retaining the existing name/email search for
 * plain numeric input. A #number matches only that ID.
 *
 * @param int[] $ids
 * @return int[]
 */
function peracrm_client_list_search_ids(array $ids, string $term): array
{
    $term = trim($term);
    $record_id = peracrm_search_record_id($term);
    $exact = $record_id > 0 && in_array($record_id, $ids, true) ? [$record_id] : [];
    if (peracrm_search_is_id_only($term)) {
        return $exact;
    }
    if ($term === '') {
        return $ids;
    }
    $term = function_exists('mb_strtolower') ? mb_strtolower($term) : strtolower($term);
    $matches = array_values(array_filter($ids, static function (int $id) use ($term, $record_id): bool {
        if ($id === $record_id) {
            return false; // Already prioritized above.
        }
        $title = (string) get_the_title($id);
        $title = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);
        if (strpos($title, $term) !== false) {
            return true;
        }
        foreach (['_peracrm_email', 'crm_primary_email', 'primary_email'] as $key) {
            $value = (string) get_post_meta($id, $key, true);
            $value = function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
            if ($value !== '' && strpos($value, $term) !== false) {
                return true;
            }
        }
        return false;
    }));
    return array_merge($exact, $matches);
}

/**
 * Keep the list's activity sort, but never let a newer text match displace an
 * exact record ID. Reorder only items already present on the filtered page.
 */
function peracrm_client_list_sort_items(array $items, string $term): array
{
    if (function_exists('wp_list_sort')) {
        $items = wp_list_sort($items, 'last_activity_ts', 'DESC', true);
    }
    $record_id = peracrm_search_record_id($term);
    if ($record_id <= 0) {
        return $items;
    }
    foreach ($items as $key => $item) {
        if ((int) ($item['id'] ?? 0) === $record_id) {
            unset($items[$key]);
            return [$key => $item] + $items;
        }
    }
    return $items;
}

/** Look up an exact ID without depending on the text-search SQL or meta rows. */
function peracrm_header_search_exact_id(int $record_id, ?array $scoped_ids): array
{
    if ($record_id <= 0 || (is_array($scoped_ids) && !in_array($record_id, array_map('intval', $scoped_ids), true))) {
        return [];
    }
    $post = get_post($record_id);
    if (!$post || $post->post_type !== 'crm_client' || !in_array($post->post_status, ['publish', 'private', 'draft', 'pending', 'future'], true)) {
        return [];
    }
    return [$record_id];
}

if (!function_exists('peracrm_header_search_matching_ids')) {
    /**
     * Return accessible matching record IDs in the canonical search order.
     *
     * Note matches are ranked first, followed by the existing client-field matches.
     * This is shared by the AJAX preview and full results page so access scopes stay consistent.
     *
     * @return int[]
     */
    function peracrm_header_search_matching_ids(string $term, ?int $limit = null): array
    {
        global $wpdb;

        $term = trim(wp_strip_all_tags($term));
        if (strlen($term) < 2) {
            return [];
        }

        $scoped_ids = peracrm_header_search_scope_client_ids();
        if (is_array($scoped_ids) && empty($scoped_ids)) {
            return [];
        }

        $numeric_id = peracrm_search_record_id($term);
        $exact_ids = peracrm_header_search_exact_id($numeric_id, $scoped_ids);
        if (peracrm_search_is_id_only($term)) {
            return $exact_ids;
        }
        $meta_keys = [
            '_peracrm_email', 'crm_primary_email', 'primary_email',
            '_peracrm_phone', 'crm_phone', 'crm_primary_phone', 'primary_phone', 'phone',
        ];
        $post_statuses = ['publish', 'private', 'draft', 'pending', 'future'];
        $like = '%' . $wpdb->esc_like($term) . '%';
        $prefix_like = $wpdb->esc_like($term) . '%';
        $meta_placeholders = implode(',', array_fill(0, count($meta_keys), '%s'));
        $status_placeholders = implode(',', array_fill(0, count($post_statuses), '%s'));
        $params = array_merge($meta_keys, $post_statuses, [$like, $like]);
        $scope_sql = '';

        if (is_array($scoped_ids)) {
            $scope_placeholders = implode(',', array_fill(0, count($scoped_ids), '%d'));
            $scope_sql = " AND p.ID IN ({$scope_placeholders})";
            $params = array_merge($params, $scoped_ids);
        }

        $params[] = $prefix_like;
        $params[] = $like;
        $limit_sql = '';
        if (null !== $limit) {
            $limit = max(1, absint($limit));
            $limit_sql = ' LIMIT %d';
            $params[] = $limit;
        }

        $sql = "
            SELECT p.ID
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID AND pm.meta_key IN ({$meta_placeholders})
            WHERE p.post_type = 'crm_client'
                AND p.post_status IN ({$status_placeholders})
                AND (p.post_title LIKE %s OR pm.meta_value LIKE %s)
                {$scope_sql}
            GROUP BY p.ID, p.post_title
            ORDER BY CASE
                WHEN p.post_title LIKE %s THEN 0
                WHEN p.post_title LIKE %s THEN 1
                ELSE 2
            END, p.post_title ASC, p.ID DESC
            {$limit_sql}
        ";

        $client_ids = array_values(array_filter(array_map('absint', (array) $wpdb->get_col($wpdb->prepare($sql, $params))))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $note_ids = peracrm_header_search_note_matching_client_ids($term, $limit);
        $ids = array_values(array_unique(array_merge($exact_ids, $note_ids, $client_ids)));

        return null === $limit ? $ids : array_slice($ids, 0, max(1, absint($limit)));
    }
}

if (!function_exists('peracrm_header_search_results')) {
    /**
     * @return array<int,array{id:int,title:string,url:string,type_label:string,stage_label:string,email:string,phone:string,note_excerpt:string}>
     */
    function peracrm_header_search_results(string $term, int $limit = 8): array
    {
        $term = trim(wp_strip_all_tags($term));
        if (strlen($term) < 2) {
            return [];
        }

        $limit = max(1, min(10, absint($limit)));
        $ids = peracrm_header_search_matching_ids($term, $limit);
        if (empty($ids)) {
            return [];
        }

        $type_options = function_exists('peracrm_client_type_options') ? (array) peracrm_client_type_options() : [];
        $stage_options = function_exists('pera_crm_get_pipeline_stages') ? (array) pera_crm_get_pipeline_stages() : [];
        $party_map = function_exists('peracrm_party_get_status_by_ids') ? (array) peracrm_party_get_status_by_ids($ids) : [];
        $note_previews = peracrm_search_is_id_only($term) ? [] : peracrm_header_search_note_previews($term, $ids);
        $results = [];
        $client_lookup = function_exists('peracrm_party_batch_get_client_ids')
            ? array_fill_keys(peracrm_party_batch_get_client_ids($ids), true) : [];

        foreach ($ids as $id) {
            $title = trim(wp_strip_all_tags((string) get_the_title($id)));
            if ('' === $title) {
                $title = sprintf(__('Client #%d', 'peracrm'), $id);
            }

            $type_key = sanitize_key((string) get_post_meta($id, '_peracrm_client_type', true));
            if ('' === $type_key) {
                $type_key = sanitize_key((string) get_post_meta($id, 'peracrm_client_type', true));
            }

            $party = isset($party_map[$id]) && is_array($party_map[$id]) ? $party_map[$id] : [];
            $stage_key = sanitize_key((string) ($party['lead_pipeline_stage'] ?? ''));
            if ('' === $stage_key) {
                $stage_key = sanitize_key((string) get_post_meta($id, '_peracrm_status', true));
            }

            $url = function_exists('pera_crm_get_client_view_url')
                ? (string) pera_crm_get_client_view_url($id)
                : home_url('/crm/client/' . $id . '/');

            $results[] = [
                'id' => $id,
                'title' => $title,
                'url' => esc_url_raw($url),
                'relationship' => isset($client_lookup[$id]) ? 'client' : 'lead',
                'relationship_label' => isset($client_lookup[$id]) ? __('Client', 'peracrm') : __('Lead', 'peracrm'),
                'type_label' => function_exists('peracrm_party_role_types')
                    ? implode(' · ', peracrm_party_role_labels(peracrm_party_role_types($id)))
                    : peracrm_header_search_label_from_key($type_key, $type_options),
                'stage_label' => peracrm_header_search_label_from_key($stage_key, $stage_options),
                'email' => peracrm_header_search_first_meta_value($id, ['_peracrm_email', 'crm_primary_email', 'primary_email']),
                'phone' => peracrm_header_search_first_meta_value($id, ['_peracrm_phone', 'crm_phone', 'crm_primary_phone', 'primary_phone', 'phone']),
                'note_excerpt' => isset($note_previews[$id]) ? (string) $note_previews[$id] : '',
            ];
        }

        return $results;
    }
}

if (!function_exists('peracrm_header_search_ajax')) {
    function peracrm_header_search_ajax(): void
    {
        if (!is_user_logged_in() || !peracrm_header_search_user_can_access()) {
            wp_send_json_error([
                'ok' => false,
                'message' => __('Unauthorized.', 'peracrm'),
            ], 403);
        }

        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'peracrm_header_search')) {
            wp_send_json_error([
                'ok' => false,
                'message' => __('Security check failed.', 'peracrm'),
            ], 403);
        }

        $term = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
        if (strlen(trim($term)) < 2) {
            wp_send_json_success([
                'ok' => true,
                'results' => [],
            ]);
        }

        $callback = static function () use ($term): void {
            wp_send_json_success([
                'ok' => true,
                'results' => peracrm_header_search_results($term, 8),
            ]);
        };

        if (function_exists('peracrm_with_target_blog')) {
            peracrm_with_target_blog($callback);
            return;
        }

        $callback();
    }
}
add_action('wp_ajax_peracrm_header_search', 'peracrm_header_search_ajax');
