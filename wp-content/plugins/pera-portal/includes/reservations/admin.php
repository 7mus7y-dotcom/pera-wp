<?php
defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    if (!pera_portal_current_user_can_access()) return;
    add_submenu_page('pera-portal','Reservations','Reservations','read','pera-portal-reservations','pera_portal_booking_admin');
}, 20);

add_action('admin_post_pera_portal_hold_hours', static function () {
    if (!pera_portal_current_user_can_access() || !pera_portal_booking_manager()) wp_die('Access denied.',403);
    check_admin_referer('pera_portal_hold_hours');
    $hours = filter_var($_POST['hours'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>720]]);
    if (!$hours) wp_die('Choose between 1 and 720 hours.',400);
    update_option('pera_portal_hold_hours',$hours);
    wp_safe_redirect(admin_url('admin.php?page=pera-portal-reservations'));
    exit;
});

function pera_portal_booking_admin()
{
    global $wpdb;
    if (!pera_portal_current_user_can_access()) wp_die('Access denied.',403);
    $manager = pera_portal_booking_manager();
    $actor = get_current_user_id();
    $active = pera_portal_booking_live();
    if ($active === null) wp_die('Reservation storage unavailable.',503);
    $table = pera_portal_booking_table();
    $where = $manager ? '' : $wpdb->prepare('WHERE advisor_id=%d',$actor);
    $history = $wpdb->get_results("SELECT * FROM $table $where ORDER BY id DESC LIMIT 100",ARRAY_A);
    ?>
    <div class="wrap">
        <h1>Reservations</h1>
        <?php if ($manager) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('pera_portal_hold_hours'); ?>
                <input type="hidden" name="action" value="pera_portal_hold_hours">
                <label>New holds expire after <input type="number" min="1" max="720" required name="hours" value="<?php echo (int) pera_portal_booking_hours(); ?>"> hours</label>
                <button class="button">Save duration</button>
            </form>
        <?php endif; ?>
        <p>Open a unit to review its history or take action. Approved reservations stay in place until a manager releases them.</p>
        <?php foreach (['Active holds and reservations'=>$active,'Recent activity (last 100)'=>$history] as $heading=>$items) : ?>
            <h2><?php echo esc_html($heading); ?></h2>
            <div style="overflow:auto"><table class="widefat striped">
            <thead><tr><th>Unit</th><th>Event</th><th>Advisor</th><th>Client ref</th><th>List price at hold</th><th>Deposit / receipt</th><th>Recorded by</th><th>Time</th><th>Hold deadline</th><th>Reason</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item) :
                $row = pera_portal_booking_view($item,$manager,$actor);
                $url = add_query_arg(['floor_id'=>$row['floor_id'],'unit'=>rawurlencode($row['unit_code'])],home_url('/portal/building/' . $row['building_id'] . '/'));
                ?>
                <tr><td><a href="<?php echo esc_url($url); ?>"><?php echo esc_html(get_the_title($row['building_id']) . ' / ' . get_the_title($row['floor_id']) . ' / ' . $row['unit_code']); ?></a></td>
                <?php foreach ([$row['event'],$row['advisor'],$row['client_ref'] ?? '—',
                    isset($row['price']) ? number_format($row['price'],2) . ' ' . $row['currency'] : '—',
                    !empty($row['deposit']) ? number_format($row['deposit'],2) . ' ' . $row['currency'] . ' / ' . $row['receipt_ref'] : '—',
                    $row['actor'],wp_date('Y-m-d H:i T',$row['created']),$row['expires'] ? wp_date('Y-m-d H:i T',$row['expires']) : '—',$row['reason'] ?? ''] as $value) : ?>
                    <td><?php echo esc_html($value); ?></td>
                <?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endforeach; ?>
    </div>
    <?php
}
