<?php
defined('ABSPATH') || exit;

// Lock collisions using the same column comparisons as uniq_client_property_type.
// Preview and apply share the plan. Never discard conflicting portfolio data.
function peracrm_cli_property_merge_plan($keep, $source, $query)
{
    global $wpdb;
    $table = peracrm_table('crm_client_property');
    $query("SELECT s.*, k.id AS keeper_id FROM $table s
            JOIN $table k ON k.property_id = s.property_id AND k.relation_type = s.relation_type
            WHERE s.client_id = $source AND k.client_id = $keep FOR UPDATE");
    $overlaps = $wpdb->last_result;
    $plan = [];
    foreach ($overlaps as $row) {
        $id = (int) $row->keeper_id;
        if ($query("SELECT * FROM $table WHERE id = $id AND client_id = $keep FOR UPDATE") !== 1) {
            throw new RuntimeException("Cannot verify keeper property link $id.");
        }
        $target = $wpdb->last_result[0];
        $changes = [];
        foreach ((array) $row as $field => $value) {
            if (in_array($field, ['id', 'keeper_id', 'client_id', 'property_id', 'relation_type'], true)
                || $value === null || $value === '' || $value === $target->$field) {
                continue;
            }
            if ($field === 'created_at') {
                if ($value < $target->created_at) $changes[$field] = $value;
            } elseif ($target->$field === null || $target->$field === '') {
                $changes[$field] = $value;
            } else {
                throw new RuntimeException("Property $row->property_id links $id and $row->id conflict on $field. Review before merging.");
            }
        }
        WP_CLI::log("Property $row->property_id ($row->relation_type): consolidate link $row->id into $id.");
        $plan[] = [$id, (int) $row->id, $changes];
    }
    return $plan;
}

/**
 * Preview consolidation into the first client. Run on a backed-up, quiet CRM.
 *
 * ## OPTIONS
 *
 * <keep>
 * : Published client whose title, advisor, profile and pipeline are retained.
 *
 * <source>
 * : Published duplicate to move to WordPress Trash.
 *
 * [--allow-different-phone]
 * : Confirm both numbers belong to the same person and retain an alternate.
 *
 * [--apply]
 * : Perform the previewed changes.
 */
function peracrm_cli_merge_clients($args, $flags)
{
    global $wpdb;
    if (count($args) !== 2 || !preg_match('/^[1-9][0-9]* [1-9][0-9]*$/D', implode(' ', $args))) {
        WP_CLI::error('Provide two numeric IDs, keeper first.');
    }
    [$keep, $source] = array_map('intval', $args);
    if ($keep === $source || get_current_blog_id() !== (int) peracrm_get_target_blog_id()) {
        WP_CLI::error('Use distinct IDs and select the CRM site with --url.');
    }
    $apply = isset($flags['apply']);
    $phones = [];
    $counts = [];
    $tables = array_fill_keys([
        'crm_notes', 'crm_reminders', 'crm_activity', 'crm_client_property',
        'crm_instruction_properties', 'crm_property_instructions', 'peracrm_appointments',
        'peracrm_whatsapp_messages', 'peracrm_notification_log', 'peracrm_facebook_lead_claims',
        'peracrm_subscribers',
    ], 'client_id');
    $tables['peracrm_deals'] = 'party_id';

    $query = static function ($sql) use ($wpdb) {
        $result = $wpdb->query($sql);
        if ($result === false) {
            // Name the operation without logging SQL or private field values.
            $operation = strtok($sql, ' ');
            if (preg_match('/^(?:UPDATE|SELECT .*? FROM|DELETE FROM) ([a-zA-Z0-9_]+)/', $sql, $match)) {
                $operation .= ' ' . $match[1];
            }
            $reason = str_contains($wpdb->last_error, 'Duplicate entry') ? ' (duplicate key)' : '';
            throw new RuntimeException("Database operation failed: $operation$reason.");
        }
        return $result;
    };
    try {
        $query('START TRANSACTION');
        foreach (array_merge([$wpdb->posts, $wpdb->postmeta], array_map('peracrm_table', array_keys($tables))) as $table) {
            $engine = $wpdb->get_var($wpdb->prepare(
                'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table
            ));
            if ($engine !== 'InnoDB') {
                throw new RuntimeException("Missing or non-transactional table: $table");
            }
        }
        if ($query("SELECT ID FROM {$wpdb->posts} WHERE ID IN ($keep,$source) AND post_type='crm_client' AND post_status='publish' FOR UPDATE") !== 2) {
            throw new RuntimeException('Both records must be published CRM clients.');
        }
        $query("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id IN ($keep,$source) FOR UPDATE");
        foreach ([$keep, $source] as $id) {
            clean_post_cache($id);
            WP_CLI::log(($id === $keep ? 'Keep ' : 'Trash ') . $id . ' ' . get_the_title($id));
            if (peracrm_get_client_linked_user_id($id) || get_post_meta($id, 'linked_user_id', true)
                || $query("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key='crm_client_id' AND meta_value='$id' LIMIT 1")) {
                throw new RuntimeException('Linked WordPress account requires manual review.');
            }
            foreach (['_peracrm_phone', 'crm_phone', '_peracrm_alternate_phone'] as $key) {
                foreach (get_post_meta($id, $key, false) as $value) {
                    if ($value === '') continue;
                    $number = peracrm_phone_match_key($value);
                    if (!$number || array_diff(peracrm_phone_match_ids($value, 3), [$keep, $source])) {
                        throw new RuntimeException('Invalid or shared number requires manual review.');
                    }
                    $phones[$number] ??= $value;
                }
            }
        }
        $emails = array_unique(array_merge(peracrm_client_email_values($keep), peracrm_client_email_values($source)));
        $email = $emails[0] ?? '';
        if (count($emails) > 1 || ($email && (!is_email($email) || get_user_by('email', $email)
            || array_diff(peracrm_find_all_client_ids_by_email($email), [$keep, $source])))) {
            throw new RuntimeException('Conflicting, invalid or account-linked email requires review.');
        }
        WP_CLI::log('Email: ' . ($email ?: 'none') . ' | Numbers: ' . implode(', ', $phones));
        foreach ($tables as $suffix => $column) {
            $table = peracrm_table($suffix);
            $counts[$suffix] = $query("SELECT $column FROM $table WHERE $column = $source FOR UPDATE");
            if ($counts[$suffix]) WP_CLI::log("$suffix: {$counts[$suffix]}");
        }
        $plan = peracrm_cli_property_merge_plan($keep, $source, $query);
        WP_CLI::log('Only contacts and listed rows transfer. Keeper profile wins. Frozen campaign history stays unchanged.');
        if (count($phones) > 1 && !isset($flags['allow-different-phone'])) {
            throw new RuntimeException('Confirm both numbers before using --allow-different-phone.');
        }
        if (!$apply) {
            $query('ROLLBACK');
            WP_CLI::success('Preview only. No changes.');
            return;
        }
        if (!EMPTY_TRASH_DAYS) throw new RuntimeException('WordPress Trash must be enabled.');
        $links = peracrm_table('crm_client_property');
        foreach ($plan as [$id, $duplicate, $changes]) {
            if ($changes && $wpdb->update($links, $changes, ['id' => $id, 'client_id' => $keep]) !== 1) {
                throw new RuntimeException("Could not consolidate property link $id.");
            }
            if ($query("DELETE FROM $links WHERE id = $duplicate AND client_id = $source") !== 1) {
                throw new RuntimeException("Could not remove overlapping property link $duplicate.");
            }
            --$counts['crm_client_property'];
        }
        foreach ($tables as $suffix => $column) {
            $table = peracrm_table($suffix);
            if ($query("UPDATE $table SET $column = $keep WHERE $column = $source") !== $counts[$suffix]) {
                throw new RuntimeException("Unexpected row count for $suffix");
            }
        }
        $primary = array_shift($phones) ?? '';
        peracrm_sync_client_contact_meta($keep, $email, $primary);
        foreach ($phones as $alternate) {
            if (!in_array($alternate, get_post_meta($keep, '_peracrm_alternate_phone', false), true)
                && !add_post_meta($keep, '_peracrm_alternate_phone', $alternate)) {
                throw new RuntimeException('Could not save alternate phone.');
            }
        }
        if (($email && get_post_meta($keep, '_peracrm_email', true) !== $email)
            || ($primary && get_post_meta($keep, '_peracrm_phone', true) !== $primary)
            || !add_post_meta($source, 'peracrm_dedupe_canonical_id', $keep, true)
            || !wp_trash_post($source) || get_post_status($source) !== 'trash') {
            throw new RuntimeException('Could not verify contacts or trash duplicate.');
        }
        $query('COMMIT');
    } catch (Throwable $error) {
        $rolled_back = $wpdb->query('ROLLBACK') !== false;
        clean_post_cache($keep);
        clean_post_cache($source);
        WP_CLI::error($error->getMessage() . ($rolled_back ? ' Rollback issued.' : ' Rollback failed. Check the database before retrying.'));
    }
    clean_post_cache($keep);
    clean_post_cache($source);
    WP_CLI::success("Merged $source into $keep.");
}
WP_CLI::add_command('peracrm merge-clients', 'peracrm_cli_merge_clients');
