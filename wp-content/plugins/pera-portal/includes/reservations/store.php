<?php
defined('ABSPATH') || exit;

function pera_portal_booking_table()
{
    global $wpdb;
    return $wpdb->prefix . 'pera_portal_reservations';
}

function pera_portal_booking_setup()
{
    global $wpdb;
    if (get_option('pera_portal_reservation_schema') !== '1') {
        $table = pera_portal_booking_table();
        // NULL allows many past events. One non-null key enforces one active claim per unit.
        $created = $wpdb->query("CREATE TABLE IF NOT EXISTS $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            unit_id bigint unsigned NOT NULL,
            live_unit bigint unsigned DEFAULT NULL,
            previous_id bigint unsigned NOT NULL DEFAULT 0,
            building_id bigint unsigned NOT NULL,
            floor_id bigint unsigned NOT NULL,
            unit_code varchar(190) NOT NULL,
            event_type varchar(20) NOT NULL,
            advisor_id bigint unsigned NOT NULL,
            actor_id bigint unsigned NOT NULL,
            client_ref varchar(100) NOT NULL,
            list_minor bigint unsigned NOT NULL,
            currency char(3) NOT NULL,
            deposit_minor bigint unsigned NOT NULL DEFAULT 0,
            receipt_ref varchar(100) NOT NULL DEFAULT '',
            reason varchar(255) NOT NULL DEFAULT '',
            created_at bigint unsigned NOT NULL,
            expires_at bigint unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY active_unit (live_unit),
            KEY unit_history (unit_id,id),
            KEY expiry (expires_at,live_unit),
            KEY building (building_id,live_unit)
        ) ENGINE=InnoDB " . $wpdb->get_charset_collate());
        if ($created === false) return;
        $engine = $wpdb->get_var($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table
        ));
        if (strtolower((string) $engine) !== 'innodb') return;
        update_option('pera_portal_reservation_schema', '1', true);
    }
    if (!wp_next_scheduled('pera_portal_expire_holds')) {
        wp_schedule_event(time() + 300, 'pera_portal_five_minutes', 'pera_portal_expire_holds');
    }
}
add_filter('cron_schedules', static function ($schedules) {
    $schedules['pera_portal_five_minutes'] = ['interval'=>300, 'display'=>'Portal hold cleanup'];
    return $schedules;
});
add_action('init', 'pera_portal_booking_setup', 8);

function pera_portal_booking_manager()
{
    return current_user_can('manage_options') || current_user_can('pera_portal_manage_reservations');
}

function pera_portal_booking_hours()
{
    return max(1, min(720, (int) get_option('pera_portal_hold_hours', 24)));
}

function pera_portal_booking_error($message, $status = 409)
{
    return new WP_Error('pera_portal_reservation', $message, ['status'=>$status]);
}

// Expired holds are immediately invisible even on sites with infrequent WP-Cron.
function pera_portal_booking_live($building = 0)
{
    global $wpdb;
    if (get_option('pera_portal_reservation_schema') !== '1') return null;
    $table = pera_portal_booking_table();
    $sql = "SELECT * FROM $table WHERE live_unit IS NOT NULL AND (expires_at=0 OR expires_at>%d)";
    if ($building) $sql .= ' AND building_id=' . (int) $building;
    $rows = $wpdb->get_results($wpdb->prepare($sql . ' ORDER BY id DESC', time()), ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return null;
    return array_column($rows, null, 'unit_id');
}

function pera_portal_booking_status($id, $status)
{
    if ($status !== 'available') return $status;
    // One lookup across the entire REST request, including building search.
    if (!isset($GLOBALS['pera_portal_booking_map'])) {
        $GLOBALS['pera_portal_booking_map'] = pera_portal_booking_live() ?? false;
    }
    $rows = $GLOBALS['pera_portal_booking_map'];
    return $rows === false || isset($rows[$id]) ? 'reserved' : $status;
}

function pera_portal_booking_insert($data, $old)
{
    global $wpdb;
    $table = pera_portal_booking_table();
    if ($old && $wpdb->update($table, ['live_unit'=>null], ['id'=>$old['id'], 'live_unit'=>$data['unit_id']]) !== 1) {
        throw new RuntimeException('Reservation changed');
    }
    if ($wpdb->insert($table, $data) !== 1) throw new RuntimeException('Reservation write failed');
    return (int) $wpdb->insert_id;
}

function pera_portal_booking_next($current, $event, $actor, $now)
{
    $next = $current;
    unset($next['id']);
    $next['previous_id'] = $current['id'];
    $next['actor_id'] = $actor;
    $next['event_type'] = $event;
    $next['created_at'] = $now;
    $next['expires_at'] = 0;
    $next['live_unit'] = $event === 'approved' ? $current['unit_id'] : null;
    return $next;
}

function pera_portal_booking_text($input, $key, $limit)
{
    $value = $input[$key] ?? '';
    return is_string($value) && strlen($value) <= $limit ? sanitize_text_field($value) : '';
}

// Caller owns the transaction and the lock on this unit. Never accept an advisor ID from the browser.
function pera_portal_booking_change($id, $input, $actor, $manager, $now, $current)
{
    global $wpdb;
    $action = $input['operation'] ?? '';
    if ($action === 'expire') return true;
    if (!$actor) return pera_portal_booking_error('Sign in to manage reservations.',403);
    if ($action === 'approve' && !$manager) return pera_portal_booking_error('Manager approval is required.',403);
    if ($action === 'hold' && $current) return pera_portal_booking_error('This unit is already held or reserved. Refresh availability.');
    if ($action === 'hold' || $action === 'approve') {
        $unit = get_post($id);
        $floor = (int) get_post_meta($id, 'floor', true);
        $building = $floor ? (int) get_post_meta($floor, 'building', true) : 0;
        if (!$unit || $unit->post_status !== 'publish' || !$building ||
            get_post_type($floor) !== 'pera_floor' || get_post_status($floor) !== 'publish' ||
            get_post_type($building) !== 'pera_building' || get_post_status($building) !== 'publish') {
            return pera_portal_booking_error('Only published inventory can be held.');
        }
        $meta = $wpdb->get_results($wpdb->prepare("SELECT meta_key,meta_value FROM {$wpdb->postmeta}
            WHERE post_id=%d AND meta_key IN ('status','price','currency','unit_code') FOR UPDATE", $id), ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('Inventory unavailable');
        $fields = array_column($meta, 'meta_value', 'meta_key');
        if (count($fields) !== count($meta) || !in_array($fields['status'] ?? '', ['', 'available'], true)) {
            return pera_portal_booking_error('The unit is no longer available.');
        }
        $price = pera_portal_hundredths($fields['price'] ?? '');
        $currency = strtoupper(trim($fields['currency'] ?? ''));
        $code = sanitize_text_field($fields['unit_code'] ?? '');
        if (!$price || !$code || !in_array($currency,['USD','EUR','GBP','TRY'],true)) {
            return pera_portal_booking_error('Check the unit code, price and currency.');
        }
        if ($action === 'approve' && $current && ($code !== $current['unit_code'] || $floor !== (int) $current['floor_id'] ||
            $building !== (int) $current['building_id'] || $currency !== $current['currency'] || $price !== (int) $current['list_minor'])) {
            return pera_portal_booking_error('Inventory changed since the hold. Review the new terms and place a fresh hold.');
        }
    }
    if ($action === 'hold') {
        $ref = pera_portal_booking_text($input, 'client_ref', 100);
        if (!$ref) return pera_portal_booking_error('Enter a short client reference.',400);
        if ($price !== pera_portal_hundredths($input['price'] ?? null) || $currency !== ($input['currency'] ?? '') ||
            $code !== ($input['unit_code'] ?? '')) {
            return pera_portal_booking_error('The unit details changed. Reload before placing a hold.');
        }
        return pera_portal_booking_insert([
            'unit_id'=>$id, 'live_unit'=>$id, 'building_id'=>$building, 'floor_id'=>$floor,
            'unit_code'=>$code, 'event_type'=>'held', 'actor_id'=>$actor, 'advisor_id'=>$actor,
            'client_ref'=>$ref, 'list_minor'=>$price, 'currency'=>$currency,
            'created_at'=>$now, 'expires_at'=>$now + 3600 * pera_portal_booking_hours(),
        ], null);
    }
    if (!$current || (int) $current['id'] !== (int) ($input['event_id'] ?? 0)) {
        return pera_portal_booking_error('This reservation changed or expired. Refresh the unit.');
    }
    $held = $current['event_type'] === 'held';
    $own = (int) $current['advisor_id'] === $actor;
    if (!$manager && !($held && $own && $action === 'release')) {
        return pera_portal_booking_error('Manager approval is required.',403);
    }
    if ($action === 'approve' && $held) {
        $next = pera_portal_booking_next($current, 'approved', $actor, $now);
        $amount = $input['deposit'] ?? '';
        $minor = $amount === '' ? 0 : pera_portal_hundredths($amount);
        $receipt = pera_portal_booking_text($input,'receipt_ref',100);
        if ($minor === null || $minor > (int) $current['list_minor'] || (bool) $minor !== (bool) $receipt) {
            return pera_portal_booking_error('Enter a valid deposit and receipt reference together, or leave both blank.',400);
        }
        $next['deposit_minor'] = $minor;
        $next['receipt_ref'] = $receipt;
    } elseif ($action === 'release' || ($action === 'reject' && $held)) {
        $next = pera_portal_booking_next($current, $action === 'reject' ? 'rejected' : 'released', $actor, $now);
        $next['reason'] = pera_portal_booking_text($input,'reason',255);
        if (!$next['reason']) return pera_portal_booking_error('Enter a reason for this decision.',400);
    } else {
        return pera_portal_booking_error('This action is no longer available.');
    }
    return pera_portal_booking_insert($next, $current);
}

function pera_portal_booking_transaction($id, $input, $actor, $manager)
{
    global $wpdb;
    if (get_option('pera_portal_reservation_schema') !== '1' || $wpdb->query('START TRANSACTION') === false) {
        return pera_portal_booking_error('Reservation storage unavailable.',503);
    }
    try {
        $table = pera_portal_booking_table();
        $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_unit' FOR UPDATE",$id));
        if ($wpdb->last_error || !$locked) throw new RuntimeException('Unit unavailable');
        $current = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE live_unit=%d FOR UPDATE",$id),ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('Reservation unavailable');
        $now = time();
        if ($current && (int) $current['expires_at'] && (int) $current['expires_at'] <= $now) {
            pera_portal_booking_insert(pera_portal_booking_next($current,'expired',0,$now),$current);
            $current = null;
        }
        $result = pera_portal_booking_change($id,$input,$actor,$manager,$now,$current);
        // Validation can only follow a legitimate expiry. Keep that audit entry.
        if ($wpdb->query('COMMIT') === false) throw new RuntimeException('Commit failed');
        unset($GLOBALS['pera_portal_booking_map']);
        return $result;
    } catch (Throwable $error) {
        $wpdb->query('ROLLBACK');
        return pera_portal_booking_error('Could not confirm the change. Refresh the unit before retrying.',503);
    }
}

add_action('pera_portal_expire_holds', static function () {
    global $wpdb;
    $table = pera_portal_booking_table();
    $ids = $wpdb->get_col($wpdb->prepare("SELECT live_unit FROM $table WHERE live_unit IS NOT NULL
        AND expires_at>0 AND expires_at<=%d ORDER BY expires_at LIMIT 100", time()));
    foreach ($ids as $id) pera_portal_booking_transaction((int) $id,['operation'=>'expire'],0,false);
});

// Protect the booking identity outside Units Manager too, including the core post editor.
function pera_portal_booking_guard_delete($decision, $post)
{
    if ($post->post_type !== 'pera_unit') return $decision;
    return pera_portal_booking_status($post->ID, 'available') === 'reserved' ? false : $decision;
}
add_filter('pre_trash_post','pera_portal_booking_guard_delete',10,2);
add_filter('pre_delete_post','pera_portal_booking_guard_delete',10,2);
