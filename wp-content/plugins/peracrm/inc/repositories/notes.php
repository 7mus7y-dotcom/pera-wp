<?php

if (!defined('ABSPATH')) {
    exit;
}

function peracrm_notes_create($client_id, $advisor_user_id, $note_body, $visibility = 'internal')
{
    return peracrm_notes_insert($client_id, $advisor_user_id, $note_body, $visibility);
}

function peracrm_notes_table_exists()
{
    global $wpdb;

    static $exists = null;
    if (null !== $exists) {
        return $exists;
    }

    $table = peracrm_table('crm_notes');
    $query = $wpdb->prepare('SHOW TABLES LIKE %s', $table);
    $exists = $wpdb->get_var($query) === $table;

    return $exists;
}

function peracrm_note_add($client_id, $advisor_user_id, $note_body, $activity_type = '', $property_ids = [])
{
    $add_note = static function () use ($client_id, $advisor_user_id, $note_body, $activity_type, $property_ids) {
        $allowed = ['phone_call', 'email_sent', 'wa_sent', 'options_sent', 'general'];
        $activity_type = sanitize_key($activity_type);
        if ($activity_type !== '' && !in_array($activity_type, $allowed, true)) {
            return 0;
        }
        $property_ids = $activity_type === 'options_sent'
            ? peracrm_notes_validate_properties(array_merge(
                is_array($property_ids) ? $property_ids : [],
                peracrm_notes_property_ids_from_text($note_body)
            ))
            : [];
        $id = peracrm_notes_insert($client_id, $advisor_user_id, $note_body, 'internal');
        if ($id && peracrm_notes_table_exists() && $activity_type) {
            update_post_meta((int)$client_id, '_peracrm_note_extra_' . (int)$id, [
                'activity_type' => $activity_type,
                'property_ids' => $property_ids,
            ]);
        } elseif ($id && !peracrm_notes_table_exists() && $activity_type) {
            $notes = peracrm_notes_fallback_get($client_id);
            if ($notes) {
                $notes[0]['activity_type'] = $activity_type;
                $notes[0]['property_ids'] = $property_ids;
                update_post_meta((int)$client_id, '_peracrm_notes_fallback', $notes);
            }
        }
        return $id;
    };

    return function_exists('peracrm_with_target_blog')
        ? (int) peracrm_with_target_blog($add_note)
        : (int) $add_note();
}

function peracrm_notes_property_ids_from_text($note_body)
{
    preg_match_all('~\bhttps?://[^\s<>"\']+~i', $note_body, $matches);
    $ids = [];
    foreach (array_unique($matches[0]) as $match) {
        $url = rtrim($match, '.,;:!?)]}');
        $parts = wp_parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (!in_array($host, ['peraproperty.com', 'www.peraproperty.com'], true)
            || isset($parts['user']) || isset($parts['port'])) {
            continue;
        }

        $id = url_to_postid($url);
        if ($id) {
            $ids[] = $id;
        }
    }
    return $ids;
}

function peracrm_notes_validate_properties($ids)
{
    if (!is_array($ids)) {
        return [];
    }
    $valid = [];
    foreach (array_slice(array_unique(array_map('absint', $ids)), 0, 40) as $id) {
        if ($id && in_array(get_post_type($id), ['property', 'bodrum-property'], true)
            && get_post_status($id) === 'publish') {
            $valid[] = $id;
        }
    }
    return $valid;
}

function peracrm_notes_enrich($client_id, $rows)
{
    if (peracrm_notes_table_exists()) {
        foreach ($rows as &$row) {
            $extra = get_post_meta((int)$client_id, '_peracrm_note_extra_' . (int)($row['id'] ?? 0), true);
            if (is_array($extra)) {
                $row['activity_type'] = $extra['activity_type'] ?? '';
                $row['property_ids'] = $extra['property_ids'] ?? [];
            }
        }
        unset($row);
    }
    return $rows;
}

function peracrm_notes_list($client_id, $limit = 50, $offset = 0)
{
    if (peracrm_notes_table_exists()) {
        return peracrm_notes_enrich($client_id, peracrm_notes_list_table($client_id, $limit, $offset));
    }

    return peracrm_notes_list_fallback($client_id, $limit, $offset);
}

function peracrm_notes_count($client_id)
{
    if (peracrm_notes_table_exists()) {
        return peracrm_notes_count_table($client_id);
    }

    return peracrm_notes_count_fallback($client_id);
}

function peracrm_notes_delete($client_id, $note_id)
{
    if (peracrm_notes_table_exists()) {
        $deleted = peracrm_notes_delete_table($client_id, $note_id);
        if ($deleted) {
            delete_post_meta((int)$client_id, '_peracrm_note_extra_' . (int)$note_id);
        }
        return $deleted;
    }

    return peracrm_notes_delete_fallback($client_id, $note_id);
}

/**
 * Update only the body of an existing internal advisor note. Keep its author,
 * activity type, linked properties and original created_at unchanged.
 */
function peracrm_notes_update_body($client_id, $note_id, $note_body)
{
    $client_id = absint($client_id);
    $note_id = absint($note_id);
    $note_body = trim(sanitize_textarea_field($note_body));
    if (!$client_id || !$note_id || $note_body === '' || strlen($note_body) > 5000) {
        return false;
    }

    if (peracrm_notes_table_exists()) {
        global $wpdb;
        $table = peracrm_table('crm_notes');
        $where = ['id' => $note_id, 'client_id' => $client_id];
        $formats = ['%d', '%d'];
        if (peracrm_notes_table_has_visibility_column()) {
            $where['visibility'] = 'internal';
            $formats[] = '%s';
        }
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT note_body FROM {$table} WHERE id = %d AND client_id = %d" .
            (peracrm_notes_table_has_visibility_column() ? " AND visibility = %s" : ''),
            ...array_merge([$note_id, $client_id], peracrm_notes_table_has_visibility_column() ? ['internal'] : [])
        ));
        if (null === $existing) {
            return false;
        }
        if ($existing === $note_body) {
            return true;
        }
        return false !== $wpdb->update($table, ['note_body' => $note_body], $where, ['%s'], $formats);
    }

    // Fallback IDs are position-based in the legacy storage scheme.
    $notes = peracrm_notes_fallback_get($client_id);
    $index = $note_id - 1;
    if (!isset($notes[$index])) {
        return false;
    }
    if ((string) ($notes[$index]['note_body'] ?? '') === $note_body) {
        return true;
    }
    $notes[$index]['note_body'] = peracrm_notes_truncate_fallback($note_body);
    return (bool) update_post_meta($client_id, '_peracrm_notes_fallback', $notes);
}

function peracrm_notes_insert($client_id, $advisor_user_id, $note_body, $visibility)
{
    $client_id = (int) $client_id;
    $advisor_user_id = (int) $advisor_user_id;
    if ($client_id <= 0 || $advisor_user_id <= 0) {
        return 0;
    }

    $note_body = sanitize_textarea_field($note_body);
    $note_body = trim($note_body);
    if ($note_body === '') {
        return 0;
    }

    $visibility = sanitize_key($visibility);
    if ($visibility === '') {
        $visibility = 'internal';
    }

    if (peracrm_notes_table_exists()) {
        return peracrm_notes_insert_table($client_id, $advisor_user_id, $note_body, $visibility);
    }

    if ($visibility !== 'internal') {
        return 0;
    }

    return peracrm_notes_insert_fallback($client_id, $advisor_user_id, $note_body);
}

function peracrm_notes_table_has_visibility_column()
{
    global $wpdb;

    static $has_column = null;
    if (null !== $has_column) {
        return $has_column;
    }

    if (!peracrm_notes_table_exists()) {
        $has_column = false;
        return $has_column;
    }

    $table = peracrm_table('crm_notes');
    $query = $wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'visibility');
    $has_column = !empty($wpdb->get_var($query));

    return $has_column;
}

function peracrm_notes_insert_table($client_id, $advisor_user_id, $note_body, $visibility)
{
    global $wpdb;

    $table = peracrm_table('crm_notes');
    $created_at = peracrm_now_mysql();

    if (peracrm_notes_table_has_visibility_column()) {
        $query = $wpdb->prepare(
            "INSERT INTO {$table} (client_id, advisor_user_id, note_body, visibility, created_at)
             VALUES (%d, %d, %s, %s, %s)",
            $client_id,
            $advisor_user_id,
            $note_body,
            $visibility,
            $created_at
        );
    } else {
        $query = $wpdb->prepare(
            "INSERT INTO {$table} (client_id, advisor_user_id, note_body, created_at)
             VALUES (%d, %d, %s, %s)",
            $client_id,
            $advisor_user_id,
            $note_body,
            $created_at
        );
    }

    $result = $wpdb->query($query);
    if (false === $result) {
        return 0;
    }

    return (int) $wpdb->insert_id;
}

function peracrm_notes_list_table($client_id, $limit, $offset)
{
    global $wpdb;

    $client_id = (int) $client_id;
    $limit = max(1, (int) $limit);
    $offset = max(0, (int) $offset);

    $table = peracrm_table('crm_notes');
    if (peracrm_notes_table_has_visibility_column()) {
        $query = $wpdb->prepare(
            "SELECT id, client_id, advisor_user_id, note_body, created_at
             FROM {$table}
             WHERE client_id = %d AND visibility = %s
             ORDER BY created_at DESC
             LIMIT %d OFFSET %d",
            $client_id,
            'internal',
            $limit,
            $offset
        );
    } else {
        $query = $wpdb->prepare(
            "SELECT id, client_id, advisor_user_id, note_body, created_at
             FROM {$table}
             WHERE client_id = %d
             ORDER BY created_at DESC
             LIMIT %d OFFSET %d",
            $client_id,
            $limit,
            $offset
        );
    }

    return $wpdb->get_results($query, ARRAY_A);
}

function peracrm_notes_count_table($client_id)
{
    global $wpdb;

    $client_id = (int) $client_id;
    $table = peracrm_table('crm_notes');

    if (peracrm_notes_table_has_visibility_column()) {
        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE client_id = %d AND visibility = %s",
            $client_id,
            'internal'
        );
    } else {
        $query = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE client_id = %d",
            $client_id
        );
    }

    return (int) $wpdb->get_var($query);
}

function peracrm_notes_delete_table($client_id, $note_id)
{
    global $wpdb;

    $client_id = (int) $client_id;
    $note_id = (int) $note_id;
    if ($client_id <= 0 || $note_id <= 0) {
        return false;
    }

    $table = peracrm_table('crm_notes');
    $where = [
        'id' => $note_id,
        'client_id' => $client_id,
    ];

    if (peracrm_notes_table_has_visibility_column()) {
        $where['visibility'] = 'internal';
    }

    $formats = [
        '%d',
        '%d',
    ];
    if (isset($where['visibility'])) {
        $formats[] = '%s';
    }

    $deleted = $wpdb->delete($table, $where, $formats);

    return !empty($deleted);
}

function peracrm_notes_insert_fallback($client_id, $advisor_user_id, $note_body)
{
    $note_body = peracrm_notes_truncate_fallback($note_body);
    if ($note_body === '') {
        return 0;
    }

    $notes = peracrm_notes_fallback_get($client_id);

    array_unshift($notes, [
        'advisor_user_id' => $advisor_user_id,
        'note_body' => $note_body,
        'created_at' => peracrm_now_mysql(),
    ]);

    if (count($notes) > 50) {
        $notes = array_slice($notes, 0, 50);
    }

    $updated = update_post_meta($client_id, '_peracrm_notes_fallback', $notes);
    if (!$updated) {
        return 0;
    }

    return 1;
}

function peracrm_notes_list_fallback($client_id, $limit, $offset)
{
    $notes = peracrm_notes_fallback_get($client_id);
    $limit = max(1, (int) $limit);
    $offset = max(0, (int) $offset);

    if ($offset >= count($notes)) {
        return [];
    }

    $limit = min($limit, 50);

    return array_slice($notes, $offset, $limit);
}

function peracrm_notes_count_fallback($client_id)
{
    $notes = peracrm_notes_fallback_get($client_id);
    return count($notes);
}

function peracrm_notes_fallback_get($client_id)
{
    $client_id = (int) $client_id;
    if ($client_id <= 0) {
        return [];
    }

    $notes = get_post_meta($client_id, '_peracrm_notes_fallback', true);
    if (!is_array($notes)) {
        return [];
    }

    foreach ($notes as $index => $note) {
        if (!is_array($note)) {
            unset($notes[$index]);
            continue;
        }

        if (empty($note['id'])) {
            $note['id'] = $index + 1;
        }

        $notes[$index] = $note;
    }

    return array_values($notes);
}

function peracrm_notes_delete_fallback($client_id, $note_id)
{
    $client_id = (int) $client_id;
    $note_id = (int) $note_id;
    if ($client_id <= 0 || $note_id <= 0) {
        return false;
    }

    $notes = peracrm_notes_fallback_get($client_id);
    if (empty($notes) || !isset($notes[$note_id - 1])) {
        return false;
    }

    array_splice($notes, $note_id - 1, 1);

    if (empty($notes)) {
        return delete_post_meta($client_id, '_peracrm_notes_fallback');
    }

    return (bool) update_post_meta($client_id, '_peracrm_notes_fallback', array_values($notes));
}

function peracrm_notes_truncate_fallback($note_body)
{
    $note_body = trim($note_body);
    if ($note_body === '') {
        return '';
    }

    if (strlen($note_body) > 2000) {
        $note_body = substr($note_body, 0, 2000);
    }

    return $note_body;
}
