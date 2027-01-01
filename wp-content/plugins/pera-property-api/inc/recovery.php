<?php
namespace Pera\Property;
defined('ABSPATH') || exit();
// Only explicitly managed metadata. Include absent keys and repeater references.
function raw_state($id, $keys)
{
    $meta = [];
    $all = get_post_meta($id);
    foreach ($keys as $k) {
        if (isset(fields()[$k])) {
            $names = [$k, '_' . $k];
        } elseif ($k === 'featured_image') {
            $names = ['_thumbnail_id'];
        } elseif ($k === 'offers') {
            $names = ['_pera_latest_offers'];
        } else {
            continue;
        }
        if ($k === 'v2_units') {
            $names = array_merge(
                $names,
                ['v2_price_usd_min', 'v2_price_usd_max', 'v2_index_flat'],
                preg_grep(
                    '/^_?v2_units_\d+_v2_(?:bedrooms|gross_size_(min|max)|price_usd_(min|max)|index_key)$/D',
                    array_keys($all),
                ),
            );
        }
        foreach ($names as $name) {
            check(count($all[$name] ?? []) <= 1, 'Duplicate metadata', 409);
            if (isset($all[$name])) {
                $meta[$name] = get_post_meta($id, $name, true);
            }
        }
    }
    ksort($meta);
    return $meta;
}
function snapshot($id, $keys)
{
    $r = record($id);
    return [
        'at' => gmdate('c'),
        'status' => $r['status'],
        'property' => array_intersect_key($r['property'], array_flip($keys)),
        'meta' => raw_state($id, $keys),
    ];
}
function refresh_record($id)
{
    // A rolled-back insert may no longer resolve to a WP_Post.
    wp_cache_delete($id,'posts');
    wp_cache_delete($id,'post_meta');
    clean_object_term_cache($id,'property');
    clean_post_cache($id);
    if (function_exists('acf_flush_value_cache')) {
        foreach (fields() as $k => $_) {
            acf_flush_value_cache($id, $k);
        }
    }
}
function write_property($id, $changes, $status, $ref, &$saved, $restore = null)
{
    $post = ['post_type' => 'property', 'post_status' => $status];
    foreach (CORE as $k => $column) {
        if (isset($changes[$k])) {
            $post[$column] = $changes[$k];
        }
    }
    if (!$id) {
        $post['post_status'] = 'draft';
        $new = wp_insert_post(wp_slash($post), true);
        check(!is_wp_error($new) && $new, 'Draft insert failed', 500);
        $id = $new;
        $saved = $id;
        update_post_meta($id, '_ppa_import', $ref);
    } else {
        target($id, true);
        $result = wp_update_post(wp_slash(['ID' => $id] + $post), true);
        check(!is_wp_error($result) && $result, 'Post update failed', 500);
    }
    check(target($id)->post_status === $status, 'Status changed', 500);
    foreach ($changes as $key => $value) {
        if (in_array($key, taxes(), true)) {
            check(!is_wp_error(wp_set_object_terms($id, $value, $key, false)), 'Term assignment failed', 500);
        } elseif ($restore !== null || isset(CORE[$key])) {
            continue;
        } elseif ($key === 'offers') {
            update_post_meta($id, '_pera_latest_offers', wp_slash($value));
        } elseif ($key === 'featured_image') {
            if ($value) {
                set_post_thumbnail($id, $value);
            } else {
                delete_post_thumbnail($id);
            }
        } else {
            $field = fields()[$key];
            check($field['live'] && !$field['readonly'], 'Schema drift', 409);
            if ($key === 'v2_units') {
                foreach ($value as &$row) {
                    $mapped = [];
                    foreach ($row as $n => $v) {
                        $mapped[catalog()[$n][0]] = $v;
                    }
                    $mapped[catalog()['v2_index_key'][0]] = '';
                    $row = $mapped;
                }
                unset($row);
            }
            update_field($field['key'], $value, $id);
            if ($key === 'v2_units') {
                pera_v2_units_reindex_on_save($id);
            }
        }
    }
    if ($restore !== null) {
        foreach (array_diff_key(raw_state($id, array_keys($changes)), $restore) as $key => $_) {
            delete_post_meta($id, $key);
        }
        foreach ($restore as $key => $v) {
            update_post_meta($id, $key, wp_slash($v));
        }
    }
    refresh_record($id);
    return $id;
}
function verify_saved($id, $changes, $status, $before, $ref, $restore)
{
    $r = record($id);
    $d = $r['property'];
    check($status === $r['status'] && ($before || $r['import_reference'] === $ref), 'Identity mismatch', 500);
    foreach (array_replace($before, $changes) as $k => $v) {
        check(array_key_exists($k, $d) && $d[$k] === $v, "Stored value mismatch: $k", 500);
        if (isset($changes[$k]) && isset(fields()[$k]) && $restore === null) {
            check(
                get_post_meta($id, '_' . $k, true) === fields()[$k]['key'],
                "ACF reference mismatch: $k",
                500,
            );
        }
    }
    if ($restore !== null) {
        check(raw_state($id, array_keys($changes)) === $restore, 'Restoration mismatch', 500);
    } else {
        verify_index($id, $d['v2_units']);
        validate_media($d, $d, []);
        privacy($d['project_name'], $d);
    }
    return $r;
}
function lock_property($id)
{
    global $wpdb;
    foreach (
        [$wpdb->posts => 'ID', $wpdb->postmeta => 'post_id', $wpdb->term_relationships => 'object_id']
        as $table => $column
    ) {
        $wpdb->get_results($wpdb->prepare("SELECT $column FROM $table WHERE $column=%d FOR UPDATE", $id));
        check(!$wpdb->last_error, 'Cannot lock property', 503);
    }
    refresh_record($id);
    require_once ABSPATH . 'wp-admin/includes/post.php';
    check(!wp_check_post_lock($id), 'An editor is working on this property', 409);
}
function transaction_start()
{
    global $wpdb;
    foreach (
        [
            $wpdb->posts,
            $wpdb->postmeta,
            $wpdb->terms,
            $wpdb->term_taxonomy,
            $wpdb->term_relationships,
            $wpdb->options,
        ]
        as $table
    ) {
        check(
            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',
                    $table,
                ),
            ) === 'InnoDB',
            'Transactional tables required',
            503,
        );
    }
    check(false !== $wpdb->query('START TRANSACTION'), 'Transaction unavailable', 503);
}
function rollback_plan($id)
{
    $snap = get_option('ppa_snapshot_' . $id);
    $now = record($id);
    check(
        $snap && $snap['after'] === $now['version'] && $snap['status'] === $now['status'],
        'No current recovery snapshot',
        409,
    );
    $prior = array_replace($now['property'], $snap['property']);
    validate_media($prior, $prior, []);
    $changes = [];
    foreach ($snap['property'] as $k => $v) {
        $changes[$k] = ['before' => $now['property'][$k], 'after' => $v];
    }
    return [
        'version' => $now['version'],
        'changes' => $changes,
        'confirmation' => digest([$id, 'rollback', $snap]),
        'changed_fields' => array_keys($changes),
        'snapshot_at' => $snap['at'],
    ];
}
function apply_change($id, $body, $s = [], $rollback = false)
{
    global $wpdb;
    if (!$id) {
        allowed('create');
    } else {
        target($id, true);
    }
    $created = [];
    $directory = null;
    $prior = null;
    $saved = 0;
    $touched = false;
    transaction_start();
    try {
        if ($id) {
            lock_property($id);
            target($id, true);
            $prior = record($id);
        }
        $plan = $rollback ? rollback_plan($id) : plan($id, $body['property'] ?? null, $s);
        check(
            $plan['changes'] &&
                ($body['confirmation'] ?? null) === $plan['confirmation'] &&
                (!$id || ($body['version'] ?? null) === $plan['version']),
            'Validate and confirm the current changes first',
            409,
        );
        $status = $prior['status'] ?? 'draft';
        if ($status === 'publish') {
            check(($body['confirmed_property_id'] ?? null) === $id, 'Confirm the published property ID', 403);
        }
        $changes = array_column($plan['changes'], 'after');
        $changes = array_combine($plan['changed_fields'], $changes);
        $snap = $id ? snapshot($id, array_keys($changes)) : null;
        $restore = $rollback ? get_option('ppa_snapshot_' . $id)['meta'] : null;
        $ref = $s['idempotency_key'] ?? '';
        $touched = true;
        if (!empty($s['media'])) {
            isolated_media($s, $changes, $created, $directory);
        }
        $saved = write_property($id, $changes, $status, $ref, $saved, $restore);
        foreach ($created as $aid) {
            check(
                wp_update_post(['ID' => $aid, 'post_parent' => $saved]) === $aid,
                'Attachment association failed',
                500,
            );
        }
        $result = verify_saved($saved, $changes, $status, $prior['property'] ?? [], $ref, $restore);
        if ($id) {
            if ($rollback) {
                delete_option('ppa_snapshot_' . $id);
            } else {
                save_option('ppa_snapshot_' . $id, $snap + ['after' => $result['version']]);
            }
        }
        if ($s) {
            $s['status'] = 'committed';
            $s['commit_hash'] = digest($body);
            $s['property_id'] = $saved;
            $s['attachments'] = $created;
            persist($s);
        }
        check(false !== $wpdb->query('COMMIT'), 'Commit failed', 500);
    } catch (\Throwable $e) {
        $ok = false !== $wpdb->query('ROLLBACK');
        if (!$touched) {
            throw $e;
        }
        try {
            foreach (array_merge($created, [$saved, $id]) as $pid) {
                if ($pid) {
                    refresh_record($pid);
                }
            }
            foreach (['ppa_snapshot_' . $id, 'ppa_session_' . ($s['import_id'] ?? '')] as $name) {
                wp_cache_delete($name, 'options');
            }
            wp_cache_delete('notoptions','options');
            if ($id) {
                $ok =
                    $ok &&
                    record($id)['version'] === $prior['version'] &&
                    raw_state($id, array_keys($changes)) === $snap['meta'];
            } elseif ($saved) {
                $ok = $ok && !get_post($saved);
            }
            foreach ($created as $aid) {
                $ok = $ok && !get_post($aid);
            }
            if ($ok) {
                $ok = remove_failed_files($directory);
            }
        } catch (\Throwable $ignored) {
            $ok = false;
        }
        throw new Problem(
            $ok
                ? 'Write failed, database restoration verified'
                : 'Recovery incomplete. Administrator review required',
            500,
            [
                'recovered' => $ok,
                'reason' => $e instanceof Problem ? $e->getMessage() : 'Unexpected write failure',
            ],
        );
    }
    // Readers may have repopulated the cache from pre-commit rows.
    refresh_record($saved);
    foreach($created as $aid) refresh_record($aid);
    if($s)wp_cache_delete('ppa_session_'.$s['import_id'],'options');
    if($id)wp_cache_delete('ppa_snapshot_'.$id,'options');
    if ($s && !cleanup($s)) {
        audit('cleanup deferred', $saved, $s['import_id']);
    }
    return $result + [
        'changed_fields' => $plan['changed_fields'],
        'verification_results' => [
            'read_back' => true,
            'status' => true,
            'fields' => true,
            'media' => true,
            'recovery' => $rollback,
        ],
        'warnings' => $plan['warnings'] ?? [],
    ];
}
