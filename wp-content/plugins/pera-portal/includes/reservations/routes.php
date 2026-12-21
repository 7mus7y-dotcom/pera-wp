<?php
defined('ABSPATH') || exit;

function pera_portal_booking_view($row, $manager, $actor)
{
    $own = (int) $row['advisor_id'] === $actor;
    $advisor = get_userdata((int) $row['advisor_id']);
    $author = $row['actor_id'] ? get_userdata((int) $row['actor_id']) : null;
    $data = [
        'id'=>(int) $row['id'], 'unit_id'=>(int) $row['unit_id'], 'unit_code'=>$row['unit_code'],
        'floor_id'=>(int) $row['floor_id'], 'building_id'=>(int) $row['building_id'],
        'advisor'=>$advisor ? $advisor->display_name : 'Former advisor',
        'actor'=>$author ? $author->display_name : ($row['actor_id'] ? 'Former user' : 'System'),
        'own'=>$own, 'event'=>$row['event_type'], 'expires'=>(int) $row['expires_at'], 'created'=>(int) $row['created_at'],
    ];
    if ($manager || $own) {
        $data += [
            'client_ref'=>$row['client_ref'], 'price'=>(int) $row['list_minor'] / 100,
            'currency'=>$row['currency'], 'deposit'=>(int) $row['deposit_minor'] / 100,
            'receipt_ref'=>$row['receipt_ref'], 'reason'=>$row['reason'],
        ];
    }
    return $data;
}

function pera_portal_booking_read(WP_REST_Request $request)
{
    global $wpdb;
    $manager = pera_portal_booking_manager();
    $actor = get_current_user_id();
    $id = absint($request->get_param('unit_id'));
    $building = absint($request->get_param('building_id'));
    $live = pera_portal_booking_live($building);
    if ($live === null) return pera_portal_booking_error('Reservation storage unavailable.',503);
    if (function_exists('apply_filters')) {
        $live = array_filter($live, static fn($row)=>apply_filters('pera_portal_staff_building',true,$row['building_id']));
    }
    $history = [];
    $status = null;
    if ($id && get_post_type($id) === 'pera_unit' && get_post_status($id) === 'publish') {
        $base = get_post_meta($id,'status',true) ?: 'available';
        $status = $base === 'available' && isset($live[$id]) ? 'reserved' : $base;
        $table = pera_portal_booking_table();
        $events = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE unit_id=%d ORDER BY id DESC LIMIT 50",$id),ARRAY_A);
        foreach ($events as $row) {
            if ($manager || (int) $row['advisor_id'] === $actor) {
                $history[] = pera_portal_booking_view($row,$manager,$actor);
            }
        }
    }
    $response = rest_ensure_response([
        'manager'=>$manager, 'hours'=>pera_portal_booking_hours(), 'status'=>$status,
        'active'=>array_values(array_map(static function ($row) use ($manager,$actor) {
            return pera_portal_booking_view($row,$manager,$actor);
        },$live)),
        'history'=>$history,
    ]);
    $response->header('Cache-Control','private, no-store');
    return $response;
}

function pera_portal_booking_write(WP_REST_Request $request)
{
    if (current_user_can('pera_call_centre') && !pera_portal_booking_manager()) return pera_portal_booking_error('Sales permission required.',403);
    $input = $request->get_json_params();
    if (!is_array($input) || !in_array($input['operation'] ?? '', ['hold','approve','reject','release'], true)) {
        return pera_portal_booking_error('Invalid action.',400);
    }
    $id = absint($request->get_param('unit_id'));
    if ($input['operation'] === 'hold') {
        $client_id = absint($request->get_param('desk_client'));
        if ($client_id) {
            if (!pera_desk_client($client_id)) return pera_desk_error('Client unavailable.',404);
            $input['client_ref'] = 'PORTAL:' . $client_id;
        } elseif (preg_match('/^portal:/i',pera_portal_booking_text($input,'client_ref',100))) {
            return pera_desk_error('Choose the client in Sales desk to link a reservation.');
        }
    }
    $result = pera_portal_booking_transaction($id,$input,get_current_user_id(),pera_portal_booking_manager());
    if (is_wp_error($result)) return $result;
    return rest_ensure_response(['event_id'=>$result]);
}

add_action('rest_api_init', static function () {
    register_rest_route(PERA_PORTAL_REST_NAMESPACE, '/reservations', [
        [
            'methods'=>WP_REST_Server::READABLE, 'callback'=>'pera_portal_booking_read',
            'permission_callback'=>'pera_portal_rest_permission_staff',
            'args'=>[
                'building_id'=>['type'=>'integer','minimum'=>0,'default'=>0],
                'unit_id'=>['type'=>'integer','minimum'=>0,'default'=>0],
            ],
        ],
        [
            'methods'=>WP_REST_Server::CREATABLE, 'callback'=>'pera_portal_booking_write',
            'permission_callback'=>'pera_portal_rest_permission_staff',
            'args'=>[
                'unit_id'=>['type'=>'integer','minimum'=>1,'required'=>true],
                'desk_client'=>['type'=>'integer','minimum'=>0],
                'event_id'=>['type'=>'integer','minimum'=>1],
            ],
        ],
    ]);
});
