<?php
defined('ABSPATH') || exit;

add_action('init',static function () {
    register_post_type('pera_development',[
        'label'=>'Portal developments','public'=>false,'show_ui'=>false,'show_in_rest'=>false,
        'supports'=>['title'],'capability_type'=>'pera_development',
    ]);
});
add_action('rest_api_init',static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE,'/office/inventory',[
        'methods'=>'GET, POST','permission_callback'=>'pera_portal_inventory_access',
        'callback'=>'pera_inventory_api',
    ]);
});

function pera_inventory_require($id,$type)
{
    if (!$id || get_post_type($id)!==$type || get_post_status($id)!=='publish' ||
        ($type!=='pera_development' && !current_user_can('edit_post',$id))) {
        throw new InvalidArgumentException('Record unavailable.');
    }
}

function pera_inventory_tree()
{
    $tree = [];
    $can_delete_development = pera_inventory_can_delete_development();
    foreach (['pera_development'=>'','pera_building'=>'_pera_development','pera_floor'=>'building'] as $type=>$parent) {
        $tree[$type]=[];
        foreach (get_posts(['post_type'=>$type,'post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC','suppress_filters'=>false]) as $post) {
            if ($parent && !current_user_can('edit_post',$post->ID)) continue;
            $record = ['id'=>$post->ID,'name'=>$post->post_title,'parent'=>$parent ? (int)get_post_meta($post->ID,$parent,true) : 0];
            if ($type==='pera_floor') $record['can_delete'] = current_user_can('delete_post',$post->ID);
            if ($type==='pera_development' && $can_delete_development) {
                $record['can_delete'] = true;
                $record['linked_buildings'] = pera_inventory_development_buildings((int)$post->ID);
                $record['trash_available'] = defined('EMPTY_TRASH_DAYS') && (bool)EMPTY_TRASH_DAYS;
            }
            $tree[$type][]=$record;
        }
    }
    return $tree;
}

function pera_inventory_structure($data)
{
    $kind = $data['kind'] ?? '';
    $parent = absint($data['parent'] ?? 0);
    $name = pera_portal_booking_text($data,'name',160);
    if ($kind==='delete_development') {
        if (!pera_inventory_can_delete_development()) return pera_desk_error('Administrator permission required.',403);
        $id = absint($data['id'] ?? 0);
        pera_inventory_require($id,'pera_development');
        return pera_inventory_delete_development($id,$data['confirm_name'] ?? null);
    }
    if ($kind==='delete_floor') {
        $id = absint($data['id'] ?? 0);
        pera_inventory_require($id,'pera_floor');
        pera_inventory_require($parent,'pera_building');
        if (!current_user_can('delete_post',$id)) return pera_desk_error('Delete permission required.',403);
        return pera_inventory_delete_floor($id,$parent);
    }
    if ($kind==='rename') {
        $type = $data['record_type'] ?? '';
        if (!$name || !in_array($type,['development','building'],true)) throw new InvalidArgumentException('Enter a name and record type.');
        $id = absint($data['id'] ?? 0);
        pera_inventory_require($id,'pera_'.$type);
        $rename = static function () use ($id,$name,$type) {
            $old = (string)get_post_field('post_title',$id);
            if ($old!==$name) {
                $saved = wp_update_post(['ID'=>$id,'post_title'=>wp_slash($name)],true);
                if (is_wp_error($saved) || !$saved) throw new RuntimeException('Unable to rename record.');
                pera_inventory_log($id,'Rename '.$type,['name'=>$old],['name'=>$name]);
            }
            return ['id'=>$id];
        };
        return $type==='development' ? pera_inventory_development_transaction($id,$rename) : $rename();
    }
    if ($kind==='assign') {
        $id = absint($data['id'] ?? 0);
        pera_inventory_require($id,'pera_building');
        pera_inventory_require($parent,'pera_development');
        try {
            return pera_inventory_development_transaction($parent,static function () use ($id,$parent) {
                pera_inventory_require($id,'pera_building');
                $old = get_post_meta($id,'_pera_development',true);
                pera_inventory_meta($id,'_pera_development',$parent);
                pera_inventory_log($id,'Assign building',['development'=>$old],['development'=>$parent]);
                return ['id'=>$id];
            });
        } finally {
            clean_post_cache($id);
        }
    }
    if (!$name || !in_array($kind,['development','building','floor'],true)) throw new InvalidArgumentException('Enter a name and record type.');
    if ($kind==='building') pera_inventory_require($parent,'pera_development');
    $number = '';
    if ($kind==='floor') {
        pera_inventory_require($parent,'pera_building');
        $number = pera_portal_booking_text($data,'number',12);
        if (!preg_match('/^-?[0-9]+$/D',$number)) throw new InvalidArgumentException('Enter a numeric floor, including zero or basement levels.');
    }
    $create = static function () use ($kind,$name,$parent,$number) {
        $id = pera_inventory_insert('pera_'.$kind,$name);
        try {
            if ($kind==='building') pera_inventory_meta($id,'_pera_development',$parent);
            if ($kind==='floor') {
                pera_inventory_meta($id,'building',$parent);
                pera_inventory_meta($id,'floor_number',$number);
            }
            pera_inventory_log($id,'Create '.$kind,[],['name'=>$name,'parent'=>$parent]);
        } catch (Throwable $e) {
            wp_delete_post($id,true);
            clean_post_cache($id);
            throw $e;
        }
        return ['id'=>$id];
    };
    return $kind==='building' ? pera_inventory_development_transaction($parent,$create) : $create();
}

function pera_inventory_plan($floor,$id,$files)
{
    if (!current_user_can('upload_files')) return pera_desk_error('Upload permission required.',403);
    $file = $files['plan'] ?? [];
    if (!empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Choose a plan to upload.');
    if ($id) {
        pera_inventory_require($id,'pera_unit');
        if ((int)get_post_meta($id,'floor',true)!==$floor) throw new InvalidArgumentException('Wrong floor.');
        require_once ABSPATH.'wp-admin/includes/file.php';
        require_once ABSPATH.'wp-admin/includes/media.php';
        require_once ABSPATH.'wp-admin/includes/image.php';
        $types = ['jpg|jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'];
        $check = wp_check_filetype_and_ext($file['tmp_name'],$file['name'],$types);
        if (!$check['type'] || !in_array($check['type'],array_values($types),true)) throw new InvalidArgumentException('Choose a JPG, PNG or PDF apartment plan.');
        $attachment = media_handle_upload('plan',$id,[],['test_form'=>false,'mimes'=>$types]);
        if (is_wp_error($attachment)) throw new InvalidArgumentException($attachment->get_error_message());
        $previous = get_post_meta($id,'unit_detail_plan',true);
        pera_inventory_meta($id,'unit_detail_plan',$attachment);
        pera_inventory_log($id,'Apartment plan',['attachment'=>$previous],['attachment'=>$attachment]);
        return ['saved'=>1];
    }
    if (filesize($file['tmp_name'])>2097152) throw new InvalidArgumentException('Floor SVGs must be under 2 MB.');
    [$svg,$ids] = pera_inventory_svg(file_get_contents($file['tmp_name']));
    $codes = array_column(array_filter(pera_inventory_units($floor),static function ($u) {return $u['published'];}),'unit_code');
    $missing = array_diff($codes,$ids);
    if ($missing) throw new InvalidArgumentException('Missing apartment IDs in drawing: '.implode(', ',array_slice($missing,0,10)));
    $previous = get_post_meta($floor,'_pera_office_svg',true);
    pera_inventory_meta($floor,'_pera_office_svg',$svg);
    pera_inventory_log($floor,'Floor drawing',['hash'=>hash('sha256',$previous)],['hash'=>hash('sha256',$svg)]);
    return ['saved'=>1];
}

function pera_inventory_dispatch($request)
{
    $write = $request->get_method()==='POST';
    $data = $write ? ($request->get_json_params() ?? $request->get_body_params()) : [];
    if (!is_array($data)) throw new InvalidArgumentException('Missing data.');
    $op = $data['op'] ?? '';
    if ($op==='structure') return pera_inventory_structure($data);
    if (in_array($op,['geometry_preview','geometry_save','geometry_existing'],true)) {
        $building=absint($data['building_id']??0);
        pera_inventory_require($building,'pera_building');
        if ($op==='geometry_existing') {
            $json=get_post_meta($building,'_pera_architecture',true);
            if (!is_string($json) || $json==='') throw new InvalidArgumentException('No saved geometry found.');
            return ['json'=>$json];
        }
        return $op==='geometry_preview'
            ? pera_geometry_build_preview($building,$data['settings']??null)
            : pera_geometry_save_preview($building,$data['settings']??null,$data['version']??null,$data['confirmed']??false);
    }
    if ($op==='geometry') {
        $building = absint($data['building_id'] ?? 0);
        pera_inventory_require($building,'pera_building');
        if (!current_user_can('upload_files')) return pera_desk_error('Upload permission required.',403);
        $file = $request->get_file_params()['model'] ?? [];
        if (!empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name'])>1000000) {
            throw new InvalidArgumentException('Choose a geometry JSON file up to 1 MB.');
        }
        $model = pera_portal_validate_model($building,file_get_contents($file['tmp_name']));
        $json = wp_json_encode($model,JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $previous = get_post_meta($building,'_pera_architecture',true);
        pera_inventory_meta($building,'_pera_architecture',$json);
        pera_inventory_log($building,'Geometry',['hash'=>hash('sha256',$previous)],['hash'=>hash('sha256',$json)]);
        return ['saved'=>1];
    }
    $floor = absint($request->get_param('floor_id'));
    if (!$write && !$floor) return pera_inventory_tree();
    pera_inventory_require($floor,'pera_floor');
    pera_inventory_require((int)get_post_meta($floor,'building',true),'pera_building');
    $id = absint($request->get_param('unit_id'));
    if (!$write && $request->get_param('activity')) {
        $building = (int)get_post_meta($floor,'building',true);
        $development = (int)get_post_meta($building,'_pera_development',true);
        $ids = [$floor,$building];
        if ($development && get_post_type($development)==='pera_development') $ids[]=$development;
        $events = [];
        foreach ($ids as $item) {
            foreach (get_post_meta($item,'_pera_inventory_event',false) as $event) {
                $event['name']=pera_desk_label($event['actor']);
                $event['action']=get_the_title($item).' · '.$event['action'];
                $events[]=$event;
            }
        }
        usort($events,static function ($a,$b) {return $b['time']<=>$a['time'];});
        return ['events'=>$events];
    }
    if (!$write && $id) {
        pera_inventory_require($id,'pera_unit');
        if ((int)get_post_meta($id,'floor',true)!==$floor) throw new InvalidArgumentException('Wrong floor.');
        $events = array_reverse(get_post_meta($id,'_pera_inventory_event',false));
        foreach ($events as &$event) $event['name']=pera_desk_label($event['actor']);
        return ['events'=>$events];
    }
    if (!$write) {
        $units = array_values(array_filter(pera_inventory_units($floor),static function ($u) {return $u['published'];}));
        $svg = pera_portal_rest_get_floor_svg_asset($floor);
        return ['units'=>$units,'columns'=>pera_inventory_columns(),'drawing'=>$svg['url']];
    }
    if ($op==='plan') return pera_inventory_plan($floor,$id,$request->get_file_params());
    if ($op==='commit') return pera_inventory_commit($floor,$data['rows'] ?? []);
    if ($op==='preview') {
        $files = $request->get_file_params();
        $rows = isset($files['sheet']) ? pera_inventory_sheet($files['sheet']) : ($data['rows'] ?? []);
        return ['changes'=>pera_inventory_changes($floor,$rows,pera_inventory_units($floor),false)];
    }
    throw new InvalidArgumentException('Unknown inventory action.');
}

function pera_inventory_api($request)
{
    try {
        $result = pera_inventory_dispatch($request);
        return is_wp_error($result) ? $result : pera_desk_response($result);
    } catch (JsonException | InvalidArgumentException $e) {
        return pera_desk_error($e->getMessage());
    } catch (Throwable $e) {
        return pera_desk_error('Inventory unavailable. Refresh and check storage before retrying.',503);
    }
}

