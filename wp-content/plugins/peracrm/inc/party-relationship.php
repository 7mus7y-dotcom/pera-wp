<?php
/**
 * CRM relationship and business roles. The primary type remains the pipeline selector.
 */
if (!defined('ABSPATH')) {
    exit;
}

const PERACRM_RELATIONSHIP_META = '_peracrm_relationship';
const PERACRM_ROLE_TYPES_META = '_peracrm_role_types';

function peracrm_party_explicit_relationship($party_id): string
{
    $value = get_post_meta((int) $party_id, PERACRM_RELATIONSHIP_META, true);
    return in_array($value, ['lead', 'client'], true) ? $value : '';
}

/** Existing contacts keep the old classification until explicitly set or their deals change. */
function peracrm_party_batch_get_client_ids(array $party_ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $party_ids), static function ($id) {
        return $id > 0;
    })));
    if (!$ids) {
        return [];
    }
    return peracrm_with_target_blog(static function () use ($ids) {
        update_meta_cache('post', $ids);
        $clients = [];
        $legacy = [];
        foreach ($ids as $id) {
            $relationship = peracrm_party_explicit_relationship($id);
            if ($relationship === 'client') {
                $clients[] = $id;
            } elseif ($relationship === '') {
                $legacy[] = $id;
            }
        }
        return array_values(array_unique(array_merge($clients, peracrm_party_batch_get_closed_won_client_ids($legacy))));
    });
}

/**
 * SQL predicate for scoped paginated admin/REST queries.
 * The expression is supplied only by repository code, never by a request.
 */
function peracrm_party_relationship_sql(string $post_id_expression): string
{
    global $wpdb;
    $legacy = "'lead'";
    if (function_exists('peracrm_deals_table_exists') && peracrm_deals_table_exists()) {
        $deals = peracrm_table('peracrm_deals');
        $legacy = "CASE WHEN EXISTS (SELECT 1 FROM {$deals} rd WHERE rd.party_id = {$post_id_expression} AND rd.stage = 'completed') THEN 'client' ELSE 'lead' END";
    }
    $key = PERACRM_RELATIONSHIP_META;
    return "COALESCE((SELECT CASE WHEN BINARY rm.meta_value IN ('lead','client') THEN rm.meta_value ELSE NULL END
        FROM {$wpdb->postmeta} rm WHERE rm.post_id = {$post_id_expression} AND rm.meta_key = '{$key}'
        ORDER BY rm.meta_id ASC LIMIT 1), {$legacy})";
}

function peracrm_party_count_clients(): int
{
    global $wpdb;
    return (int) peracrm_with_target_blog(static function () use ($wpdb) {
        $relationship = peracrm_party_relationship_sql('p.ID');
        return $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type='crm_client'
            AND p.post_status IN ('publish','private','draft','pending','future') AND {$relationship}='client'");
    });
}

/** Pin the legacy classification before an ordinary deal mutation can change it. */
function peracrm_party_pin_relationship(int $party_id): bool
{
    return peracrm_with_target_blog(static function () use ($party_id) {
        if (get_post_type($party_id) !== 'crm_client') {
            return false;
        }
        if (peracrm_party_explicit_relationship($party_id) !== '') {
            return true;
        }
        $previous = peracrm_party_get_derived_type($party_id);
        if (metadata_exists('post', $party_id, PERACRM_RELATIONSHIP_META)) {
            update_post_meta($party_id, PERACRM_RELATIONSHIP_META, $previous);
        } else {
            add_post_meta($party_id, PERACRM_RELATIONSHIP_META, $previous, true);
        }
        return peracrm_party_explicit_relationship($party_id) !== '';
    });
}

function peracrm_party_initialize_relationship($post_id, $post, $update): void
{
    if (!$update && $post->post_type === 'crm_client' && get_current_blog_id() === peracrm_with_target_blog('get_current_blog_id')) {
        add_post_meta($post_id, PERACRM_RELATIONSHIP_META, 'lead', true);
    }
}
add_action('wp_insert_post', 'peracrm_party_initialize_relationship', 10, 3);

/** A single audited mutation; deliberately never touches the deal repository. */
function peracrm_party_set_relationship(int $party_id, string $value, int $actor_id): bool
{
    if (!in_array($value, ['lead', 'client'], true) || $actor_id <= 0) {
        return false;
    }
    return peracrm_with_target_blog(static function () use ($party_id, $value, $actor_id) {
        global $wpdb;
        if (get_post_type($party_id) !== 'crm_client' || !peracrm_user_can_access_client($actor_id, $party_id)
            || (!user_can($actor_id, 'edit_crm_clients') && !user_can($actor_id, 'manage_options'))) {
            return false;
        }
        if ($wpdb->query('START TRANSACTION') === false) {
            return false;
        }
        $committed = false;
        try {
            // Serialize relationship changes for this party and refresh any primed meta.
            $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='crm_client' FOR UPDATE", $party_id));
            if ((int) $locked !== $party_id) {
                return false;
            }
            wp_cache_delete($party_id, 'post_meta');
            $previous = peracrm_party_get_derived_type($party_id);
            if ($previous === $value && peracrm_party_explicit_relationship($party_id) === $value) {
                $committed = $wpdb->query('COMMIT') !== false;
                return $committed;
            }
            if (!update_post_meta($party_id, PERACRM_RELATIONSHIP_META, $value)) {
                return false;
            }
            if ($previous !== $value && !peracrm_activity_insert($party_id, 'relationship_changed', [
                'from' => $previous, 'to' => $value, 'actor_user_id' => $actor_id,
            ])) {
                return false;
            }
            $committed = $wpdb->query('COMMIT') !== false;
            return $committed;
        } finally {
            if (!$committed) {
                $wpdb->query('ROLLBACK');
            }
            wp_cache_delete($party_id, 'post_meta');
        }
    });
}

function peracrm_party_primary_type(int $party_id): string
{
    return peracrm_with_target_blog(static function () use ($party_id): string {
        $type = get_post_meta($party_id, '_peracrm_client_type', true) ?: get_post_meta($party_id, 'peracrm_client_type', true);
        $type = is_string($type) ? sanitize_key($type) : '';
        if ($type === 'buyers') {
            $type = 'buyer';
        }
        return isset(peracrm_client_type_options()[$type]) ? $type : '';
    });
}

function peracrm_party_role_for_type(string $type): string
{
    return in_array($type, ['seller', 'landlord', 'agent'], true) ? $type : 'buyer';
}

/** One subtype for Buyer; primary wins if it belongs to the same role. */
function peracrm_party_normalize_role_types(array $types, string $primary = ''): array
{
    $roles = [];
    $options = peracrm_client_type_options();
    foreach ($types as $type) {
        if (is_string($type) && isset($options[$type])) {
            $roles[peracrm_party_role_for_type($type)] = $type;
        }
    }
    if (isset($options[$primary])) {
        $roles[peracrm_party_role_for_type($primary)] = $primary;
    }
    return array_values($roles);
}

function peracrm_party_role_types(int $party_id): array
{
    return peracrm_with_target_blog(static function () use ($party_id): array {
        $primary = peracrm_party_primary_type($party_id);
        $stored = get_post_meta($party_id, PERACRM_ROLE_TYPES_META, true);
        $roles = peracrm_party_normalize_role_types(is_array($stored) ? $stored : [], $primary);
        return $roles ?: ['buyer']; // Legacy unclassified leads are still in Buyers.
    });
}

function peracrm_party_has_type(int $party_id, string $type): bool
{
    $types = peracrm_party_role_types($party_id);
    if (in_array($type, ['', 'buyer', 'buyers'], true)) {
        return (bool) array_intersect($types, ['buyer', 'citizenship', 'investor', 'lifestyle']);
    }
    return in_array($type, $types, true);
}

function peracrm_party_role_labels(array $types): array
{
    $options = peracrm_client_type_options();
    return array_values(array_map(static function ($type) use ($options) {
        if (in_array($type, ['citizenship', 'investor', 'lifestyle'], true)) {
            return sprintf(__('Buyer · %s', 'peracrm'), $options[$type]);
        }
        return $options[$type] ?? $type;
    }, $types));
}

function peracrm_party_store_role_types(int $party_id, array $types): bool
{
    return peracrm_with_target_blog(static function () use ($party_id, $types): bool {
        $types = peracrm_party_normalize_role_types($types);
        if (get_post_meta($party_id, PERACRM_ROLE_TYPES_META, true) === $types) {
            return true;
        }
        return (bool) update_post_meta($party_id, PERACRM_ROLE_TYPES_META, $types);
    });
}

/** Existing primary-type writes retain previously selected roles and Buyer subtype. */
function peracrm_party_set_primary_type(int $party_id, string $type): bool
{
    return peracrm_with_target_blog(static function () use ($party_id, $type): bool {
        if ($type !== '' && !isset(peracrm_client_type_options()[$type])) {
            return false;
        }
        $old = peracrm_party_primary_type($party_id);
        if ($old === $type) {
            return true;
        }
        $stored = get_post_meta($party_id, PERACRM_ROLE_TYPES_META, true);
        $types = peracrm_party_normalize_role_types(is_array($stored) ? $stored : [], $old);
        if ($type !== '') {
            $types = peracrm_party_normalize_role_types($types, $type);
        }
        if (!peracrm_party_store_role_types($party_id, $types)) {
            return false;
        }
        // Clear both canonical and legacy keys so the old primary cannot reappear.
        if ($type === '') {
            delete_post_meta($party_id, '_peracrm_client_type');
            delete_post_meta($party_id, 'peracrm_client_type');
            return peracrm_party_primary_type($party_id) === '';
        }
        return (bool) update_post_meta($party_id, '_peracrm_client_type', $type)
            || peracrm_party_primary_type($party_id) === $type;
    });
}

/** Exact role membership meta query for admin filters, including legacy primary fields. */
function peracrm_party_type_meta_query(string $type): array
{
    $types = in_array($type, ['buyer', 'buyers'], true)
        ? ['buyer', 'buyers', 'citizenship', 'investor', 'lifestyle'] : [$type];
    $query = [
        'relation' => 'OR',
        ['key' => '_peracrm_client_type', 'value' => $types, 'compare' => 'IN'],
        ['relation' => 'AND',
            ['key' => 'peracrm_client_type', 'value' => $types, 'compare' => 'IN'],
            ['relation' => 'OR',
                ['key' => '_peracrm_client_type', 'compare' => 'NOT EXISTS'],
                ['key' => '_peracrm_client_type', 'value' => '', 'compare' => '='],
            ],
        ],
    ];
    foreach ($types as $value) {
        $query[] = ['key' => PERACRM_ROLE_TYPES_META, 'value' => '"' . $value . '"', 'compare' => 'LIKE'];
    }
    if (in_array($type, ['buyer', 'buyers'], true)) {
        $query[] = ['relation' => 'AND',
            ['relation' => 'OR', ['key' => '_peracrm_client_type', 'compare' => 'NOT EXISTS'], ['key' => '_peracrm_client_type', 'value' => '']],
            ['relation' => 'OR', ['key' => 'peracrm_client_type', 'compare' => 'NOT EXISTS'], ['key' => 'peracrm_client_type', 'value' => '']],
            ['relation' => 'OR', ['key' => PERACRM_ROLE_TYPES_META, 'compare' => 'NOT EXISTS'], ['key' => PERACRM_ROLE_TYPES_META, 'value' => ['','a:0:{}'], 'compare' => 'IN']],
        ];
    }
    return $query;
}
