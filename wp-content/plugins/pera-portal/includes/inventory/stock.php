<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/../helpers/unit-plan.php';

function pera_inventory_columns()
{
    return array_merge(['floor_id','unit_id','version','unit_code','unit_type','price','currency','status','net_size','gross_size','sort_order'],pera_portal_unit_search_fields());
}

function pera_inventory_meta($id,$key,$value)
{
    if (get_post_meta($id,$key,true)===(string)$value) return;
    if (!update_post_meta($id,$key,wp_slash((string)$value))) throw new RuntimeException('Could not save inventory.');
}

function pera_inventory_log($id,$action,$before,$after)
{
    $event = ['time'=>time(),'actor'=>get_current_user_id(),'action'=>$action,'before'=>$before,'after'=>$after];
    if (!add_post_meta($id,'_pera_inventory_event',wp_slash($event))) throw new RuntimeException('Could not record inventory history.');
}

function pera_inventory_record($id,$floor)
{
    $row = ['unit_id'=>$id,'floor_id'=>$floor];
    foreach (array_slice(pera_inventory_columns(),3) as $key) {
        $meta = in_array($key,pera_portal_unit_search_fields(),true) ? '_pera_'.$key : $key;
        $row[$key] = (string)get_post_meta($id,$meta,true);
    }
    $row['currency'] = strtoupper($row['currency'] ?: 'GBP');
    $row['status'] = $row['status'] ?: 'available';
    $row['version'] = hash('sha256',serialize($row));
    return $row;
}

function pera_inventory_validate($input,$old)
{
    $fields = array_slice(pera_inventory_columns(),3);
    $row = array_intersect_key($input+$old,array_flip($fields));
    foreach ($row as $key=>$value) {
        if (!is_scalar($value) || strlen((string)$value)>512) throw new InvalidArgumentException("Check $key.");
        $row[$key] = trim((string)$value);
    }
    $row += array_fill_keys($fields,'');
    $row['status'] = strtolower($row['status']);
    $row['currency'] = strtoupper($row['currency']);
    if ($row['unit_code']==='' || sanitize_text_field($row['unit_code'])!==$row['unit_code'] ||
        !in_array($row['status'],pera_portal_units_manager_get_allowed_statuses(),true) ||
        !in_array($row['currency'],pera_portal_units_manager_get_allowed_currencies(),true)) {
        throw new InvalidArgumentException('Check unit code, currency and status.');
    }
    foreach (['net_size','gross_size','price','bedrooms'] as $key) {
        $row[$key]=str_replace(',','.',$row[$key]);
        if ($row[$key]!=='' && pera_portal_hundredths($row[$key])===null) throw new InvalidArgumentException("Check $key. Use up to two decimal places.");
    }
    if ($row['price']!=='' && !pera_portal_hundredths($row['price'])) throw new InvalidArgumentException('Price must be positive or blank.');
    if ($row['sort_order']!=='' && !preg_match('/^-?[0-9]+$/D',$row['sort_order'])) throw new InvalidArgumentException('Use a whole sort order.');
    $clean = pera_portal_units_manager_normalize_import_row($row);
    if (array_diff($fields,array_keys($clean))) throw new InvalidArgumentException('Use yes, no or blank for balcony and terrace.');
    return $clean;
}

function pera_inventory_units($floor,$lock=false)
{
    global $wpdb;
    // Lock in a fixed order, before reading any reservation snapshot.
    $sql = "SELECT p.ID,p.post_status FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
        WHERE m.meta_key='floor' AND m.meta_value=%s AND p.post_type='pera_unit'
        AND p.post_status IN ('publish','private','draft') ORDER BY p.ID";
    $posts = $wpdb->get_results($wpdb->prepare($sql.( $lock ? ' FOR UPDATE' : '' ),(string)$floor));
    if ($wpdb->last_error || !is_array($posts)) throw new RuntimeException('Inventory unavailable.');
    $live = pera_portal_booking_live();
    if ($live===null) throw new RuntimeException('Reservation storage unavailable.');
    $units = [];
    foreach ($posts as $post) {
        $id = (int)$post->ID;
        if ($lock) wp_cache_delete($id,'post_meta');
        $units[$id] = pera_inventory_record($id,$floor)+[
            'published'=>$post->post_status==='publish','held'=>isset($live[$id]),
            'plan'=>pera_portal_resolve_unit_plan($id)['has_plan'],
        ];
    }
    return $units;
}

function pera_inventory_changes($floor,$rows,$units,$commit)
{
    if (!is_array($rows) || !$rows || count($rows)>500) throw new InvalidArgumentException('Choose 1–500 apartments on a single floor.');
    $codes = $seen = $changes = [];
    foreach ($units as $id=>$unit) $codes[strtolower($unit['unit_code'])][]=$id;
    foreach (array_values($rows) as $i=>$input) {
        $prefix = 'Row '.($i+1).': ';
        if (!is_array($input) || !is_scalar($input['unit_code'] ?? null)) throw new InvalidArgumentException($prefix.'Missing unit code.');
        $code = strtolower(trim((string)$input['unit_code']));
        if (isset($seen[$code]) || count($codes[$code] ?? [])>1) throw new InvalidArgumentException($prefix.'Duplicate or ambiguous unit code.');
        $seen[$code]=true;
        $id = $codes[$code][0] ?? 0;
        $old = $units[$id] ?? [];
        if ($id && isset($input['unit_id']) && (string)$input['unit_id']==='0') {
            throw new InvalidArgumentException($prefix.'Apartment already exists. Open it with Edit.');
        }
        if (($id && (!$old['published'] || !current_user_can('edit_post',$id))) ||
            (!empty($input['floor_id']) && (string)$floor!==(string)$input['floor_id']) ||
            (($commit || !empty($input['unit_id'])) && (string)($input['unit_id'] ?? '')!==(string)$id) ||
            (($commit || !empty($input['version'])) && ($input['version'] ?? '')!==($old['version'] ?? ''))) {
            throw new InvalidArgumentException($prefix.'Floor, ID or version mismatch. Refresh the inventory and try again.');
        }
        try { $next = pera_inventory_validate($input,$old); }
        catch (InvalidArgumentException $e) { throw new InvalidArgumentException($prefix.$e->getMessage()); }
        if ($id && !array_diff_assoc($next,$old)) continue;
        if (!empty($old['held'])) throw new InvalidArgumentException($prefix.'Active hold or reservation. Resolve it first.');
        $changes[] = ['before'=>array_intersect_key($old,$next),
            'after'=>$next+['unit_id'=>$id,'floor_id'=>$floor,'version'=>$old['version'] ?? '']];
    }
    return $changes;
}

function pera_inventory_insert($type,$name)
{
    $id = wp_insert_post(wp_slash(['post_type'=>$type,'post_title'=>$name,'post_status'=>'publish']),true);
    if (is_wp_error($id) || !$id) throw new RuntimeException('Could not create record.');
    return (int)$id;
}

function pera_inventory_commit($floor,$rows)
{
    global $wpdb;
    $touched = [];
    if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException('Storage unavailable.');
    try {
        $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_floor' AND post_status='publish' FOR UPDATE",$floor));
        if (!$locked) throw new RuntimeException('Floor unavailable.');
        $changes = pera_inventory_changes($floor,$rows,pera_inventory_units($floor,true),true);
        foreach ($changes as $change) {
            $row = $change['after'];
            $id = $row['unit_id'] ?: pera_inventory_insert('pera_unit',$row['unit_code']);
            $touched[]=$id;
            pera_inventory_meta($id,'floor',$floor);
            foreach (array_slice(pera_inventory_columns(),3) as $key) {
                $meta = in_array($key,pera_portal_unit_search_fields(),true) ? '_pera_'.$key : $key;
                pera_inventory_meta($id,$meta,$row[$key]);
            }
            unset($row['version'],$row['unit_id'],$row['floor_id']);
            pera_inventory_log($id,$change['before']?'Update':'Create',$change['before'],$row);
        }
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException('Could not commit inventory.');
        return ['saved'=>count($changes)];
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw $e;
    } finally {
        foreach ($touched as $id) {
            wp_cache_delete($id,'post_meta');
            wp_cache_delete($id,'posts');
        }
        wp_cache_set_posts_last_changed();
    }
}
 
// Empty floors only. Use the same floor lock as apartment commits and keep the
// post, metadata and media intact in Trash (never permanently delete here).
function pera_inventory_delete_floor($floor,$building)
{
    global $wpdb;
    if (!defined('EMPTY_TRASH_DAYS') || !EMPTY_TRASH_DAYS) {
        throw new InvalidArgumentException('Trash is disabled. Enable WordPress Trash before deleting floors.');
    }
    if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException('Storage unavailable.');
    try {
        $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_floor' AND post_status='publish' FOR UPDATE",$floor));
        if (!$locked || $wpdb->last_error) throw new InvalidArgumentException('Floor unavailable. Refresh inventory.');
        clean_post_cache($floor);
        if ((int)get_post_meta($floor,'building',true)!==$building ||
            !current_user_can('edit_post',$floor) || !current_user_can('delete_post',$floor) ||
            get_post_type($building)!=='pera_building' || get_post_status($building)!=='publish' ||
            !current_user_can('edit_post',$building)) {
            throw new InvalidArgumentException('Floor or building unavailable.');
        }
        // Include drafts, private, trashed and other unit statuses, irrespective
        // of visibility or the current user's permissions to see individual units.
        $child = $wpdb->get_var($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
            WHERE p.post_type='pera_unit' AND m.meta_key='floor' AND m.meta_value=%s LIMIT 1 FOR UPDATE",(string)$floor));
        if ($wpdb->last_error) throw new RuntimeException('Inventory unavailable.');
        if ($child) throw new InvalidArgumentException('This floor still has apartments (including unpublished or trashed records). No floor was deleted.');
        $name = get_the_title($floor);
        $trashed = wp_trash_post($floor);
        if (!$trashed || get_post_status($floor)!=='trash') throw new RuntimeException('Could not move floor to Trash.');
        pera_inventory_log($building,'Delete floor',['id'=>$floor,'name'=>$name,'status'=>'publish'],['id'=>$floor,'name'=>$name,'status'=>'trash']);
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException('Could not commit floor deletion.');
        return ['id'=>$floor,'deleted'=>true];
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw $e;
    } finally {
        clean_post_cache($floor);
        wp_cache_delete($building,'post_meta');
        wp_cache_set_posts_last_changed();
    }
}

// Development deletion is an administrator-only operation, not an ordinary
// inventory-edit grant. Core's existing permission and building-scope REST
// policy still applies to the inventory endpoint.
function pera_inventory_can_delete_development()
{
    if (!pera_portal_inventory_access()) return false;
    return current_user_can('manage_options') ||
        in_array('pera_portal_admin',(array)wp_get_current_user()->roles,true);
}

// Use a current, unfiltered read of every linked building, including drafts,
// trash and buildings outside a user's visible catalogue. Never cascade.
function pera_inventory_development_buildings($development,$lock=false)
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
        WHERE p.post_type='pera_building' AND m.meta_key='_pera_development' AND CAST(m.meta_value AS UNSIGNED)=%d ORDER BY p.ID".($lock?' FOR UPDATE':''),(string)$development));
    if ($wpdb->last_error || !is_array($rows)) throw new RuntimeException('Inventory unavailable.');
    return count(array_unique(array_map('intval',array_column($rows,'ID'))));
}

// All Portal operations that add a building to a development or rename/delete
// the development take the same parent lock to prevent a stale empty check.
function pera_inventory_development_transaction($development,callable $operation)
{
    global $wpdb;
    if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException('Storage unavailable.');
    try {
        $locked = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID=%d AND post_type='pera_development' AND post_status='publish' FOR UPDATE",$development));
        if (!$locked || $wpdb->last_error) throw new InvalidArgumentException('Development unavailable. Refresh inventory.');
        clean_post_cache($development);
        $result = $operation();
        if ($wpdb->query('COMMIT')===false) throw new RuntimeException('Could not commit development change.');
        return $result;
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        throw $e;
    } finally {
        clean_post_cache($development);
        if (isset($result['id']) && (int)$result['id']!==$development) clean_post_cache((int)$result['id']);
        wp_cache_set_posts_last_changed();
    }
}

function pera_inventory_delete_development($development,$confirmation)
{
    if (!pera_inventory_can_delete_development()) throw new InvalidArgumentException('Administrator permission required.');
    if (!defined('EMPTY_TRASH_DAYS') || !EMPTY_TRASH_DAYS) {
        throw new InvalidArgumentException('Trash is disabled. Enable WordPress Trash before deleting developments.');
    }
    return pera_inventory_development_transaction($development,static function () use ($development,$confirmation) {
        $name = (string)get_post_field('post_title',$development,'raw');
        if (!is_string($confirmation) || $confirmation!==$name) {
            throw new InvalidArgumentException('Enter the current development name exactly to confirm.');
        }
        if (pera_inventory_development_buildings($development,true)>0) {
            throw new InvalidArgumentException('This development still has linked buildings (including unpublished or trashed records). No development was deleted.');
        }
        $trashed = wp_trash_post($development);
        if (!$trashed || get_post_status($development)!=='trash') throw new RuntimeException('Could not move development to Trash.');
        pera_inventory_log($development,'Delete development',['id'=>$development,'name'=>$name,'status'=>'publish'],['id'=>$development,'name'=>$name,'status'=>'trash']);
        return ['id'=>$development,'deleted'=>true];
    });
}
