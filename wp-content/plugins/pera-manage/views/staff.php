<?php
use Pera\Core\Staff;
use Pera\Core\AccessPlans;

defined('ABSPATH') || exit;
if (!current_user_can('manage_options') || !current_user_can('pera_access_manage_dashboard')) {
    wp_die('Administrator access required.', '', ['response'=>403]);
}
$messages = [
    'create'=>'Staff account created. Review access below before sending the setup link.',
    'invite'=>'WordPress accepted the setup email for sending. Delivery is unconfirmed.',
    'update'=>'Application access updated.',
    'pause'=>is_multisite() && !is_super_admin() ? 'Site application grants paused.' : 'Managed application access paused. Existing sessions ended.',
];
$result = is_string($_GET['staff_result'] ?? null) ? $_GET['staff_result'] : '';
$from = is_string($_GET['from'] ?? null) ? sanitize_key(wp_unslash($_GET['from'])) : '';
$seed = $plans[$from] ?? null;
$staff = get_users(['role'=>Staff::ROLE, 'orderby'=>'display_name', 'order'=>'ASC']);
$fields = static function (array $r) {
    foreach (['crm'=>'CRM employee', 'portal'=>'Portal employee', 'quotes'=>'Create Portal quotes'] as $key=>$label) {
        echo '<label><input type="checkbox" name="' . esc_attr($key) . '" value="yes" '
            . checked(!empty($r[$key]), true, false) . '> ' . esc_html($label) . '</label>';
    }
};
$hidden = static function ($user, $record) {
    wp_nonce_field('pera_staff');
    echo '<input type="hidden" name="staff_id" value="' . (int) $user->ID . '">';
    echo '<input type="hidden" name="revision" value="' . esc_attr(AccessPlans::revision($record)) . '">';
};
?>
<?php if (isset($messages[$result])) : ?>
    <p class="pera-notice" role="status"><?php echo esc_html($messages[$result]); ?></p>
<?php endif; ?>
<h2 class="pera-heading">Staff accounts</h2>
<p>Only dedicated Pera staff accounts appear here. Administrators, existing roles, clients and leads stay separate.</p>
<p>CRM and Portal include the standard employee workflows. Quote creation requires Portal access. Website management is excluded. Other template settings, including project limits, are previews only.</p>
<?php if (!$staff) : ?><p>No Pera staff accounts yet.</p><?php endif; ?>
<?php foreach ($staff as $person) :
    if (!Staff::editable($person)) continue;
    $record = Staff::record($person->ID);
    $active = !empty($record['active']);
    $access = [];
    if ($active && !empty($record['crm'])) $access[] = 'CRM';
    if ($active && !empty($record['portal'])) $access[] = 'Portal';
    if ($active && !empty($record['quotes'])) $access[] = 'Create quotes';
    ?>
    <details class="pera-card">
        <summary><?php echo esc_html($person->display_name . ' · ' . ($active ? implode(' + ', $access) : 'Paused')); ?></summary>
        <p><?php echo esc_html($person->user_email); ?> · <?php echo !empty($record['invited']) ? 'Last setup request ' . esc_html(wp_date('j M Y H:i', $record['invited'])) : 'No setup link sent from Manage'; ?></p>
        <form class="pera-row pm-filters" method="post">
            <?php $hidden($person, $record); $fields($record); ?>
            <label><input type="checkbox" name="confirm" value="yes" required> Confirm employee permissions</label>
            <button class="pera-btn pera-btn--primary" name="staff_action" value="update"><?php echo $active ? 'Update access' : 'Resume access'; ?></button>
        </form>
        <?php if ($active) : ?>
            <?php if (!is_multisite() || is_super_admin()) : ?>
            <form class="pera-row pm-filters" method="post">
                <?php $hidden($person, $record); ?>
                <label><input type="checkbox" name="confirm" value="yes" required> Email a new password setup link to this account</label>
                <button class="pera-btn pera-btn--secondary" name="staff_action" value="invite">Send setup link</button>
            </form>
            <?php endif; ?>
            <form method="post">
                <?php $hidden($person, $record); ?>
                <p>Pausing removes these application grants. <?php if (!is_multisite() || is_super_admin()) echo 'All WordPress sessions for this user will end.'; ?> The WordPress account remains available.</p>
                <button class="pera-btn pera-btn--secondary" name="staff_action" value="pause">Pause access</button>
            </form>
        <?php endif; ?>
    </details>
<?php endforeach; ?>
<h2 class="pera-heading">New staff account</h2>
<?php if (is_multisite() || !current_user_can('create_users') || !current_user_can('promote_users')) : ?>
    <p>Create a dedicated Pera staff account in WordPress first, then manage its permissions here.</p>
<?php else : ?>
    <form method="get" class="pera-row pm-filters">
        <label class="pera-field">Starting template
            <select class="pera-input" name="from">
                <option value="">No permissions selected</option>
                <?php foreach ($plans as $key=>$plan) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($key, $from); ?>><?php echo esc_html($plan['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="pera-btn pera-btn--secondary">Load choices</button>
    </form>
    <form method="post" class="pera-stack">
        <?php wp_nonce_field('pera_staff'); ?>
        <div class="pera-grid">
            <label class="pera-field">Full name<input class="pera-input" name="person" required autocomplete="off"></label>
            <label class="pera-field">Work email<input class="pera-input" name="email" type="email" required autocomplete="off"></label>
        </div>
        <?php if ($seed) : ?><p>Review the choices copied from <?php echo esc_html($seed['name']); ?>. Later template edits will leave this account unchanged.</p><?php endif; ?>
        <div class="pera-row"><?php $fields(['crm'=>isset($seed['rules']['crm']), 'portal'=>isset($seed['rules']['portal']), 'quotes'=>isset($seed['rules']['portal.quotes.create'])]); ?></div>
        <label><input type="checkbox" name="confirm" value="yes" required> I approve the selected application access now. I will send the setup link separately.</label>
        <div><button class="pera-btn pera-btn--primary" name="staff_action" value="create">Create staff account</button></div>
    </form>
<?php endif; ?>
