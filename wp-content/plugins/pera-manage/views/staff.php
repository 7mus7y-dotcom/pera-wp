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
    'profile'=>'Staff display name updated.',
    'enroll'=>'Existing account enrolled. Previous role replaced, user ID retained and sessions ended.',
    'logout'=>'All sessions ended.',
    'pause'=>is_multisite() && !is_super_admin() ? 'Site application grants paused.' : 'Managed application access paused. Existing sessions ended.',
];
$result = is_string($_GET['staff_result'] ?? null) ? $_GET['staff_result'] : '';
$from = is_string($_GET['from'] ?? null) ? sanitize_key(wp_unslash($_GET['from'])) : '';
$seed = $plans[$from] ?? null;
$canCreate = !is_multisite() && current_user_can('create_users') && current_user_can('promote_users');
$new = isset($_GET['new']) || $seed !== null;
$search = is_string($_GET['staff_search'] ?? null) ? trim(sanitize_text_field(wp_unslash($_GET['staff_search']))) : '';
$status = is_string($_GET['staff_status'] ?? null) ? sanitize_key(wp_unslash($_GET['staff_status'])) : '';
$statuses = ['active'=>'Active', 'paused'=>'Paused', 'legacy'=>'Eligible existing role', 'protected'=>'Protected / other role'];
$query = ['role__in'=>Staff::directoryRoles(), 'orderby'=>'display_name', 'order'=>'ASC'];
if ($search !== '') {
    $query['search'] = '*' . $search . '*';
    $query['search_columns'] = ['display_name', 'user_login', 'user_email'];
}
$staff = $new ? [] : get_users($query);
if (isset($statuses[$status])) {
    $staff = array_values(array_filter($staff, static fn($user)=>Staff::directoryStatus($user) === $status));
}
$buildings = post_type_exists('pera_building') ? get_posts(['post_type'=>'pera_building', 'numberposts'=>-1, 'post_status'=>'publish','orderby'=>'title','order'=>'ASC']) : [];
$fields = static function (array $r) use ($buildings) {
    $rules = $r['rules'] ?? [];
    require __DIR__.'/access-fields.php';
    $scope = $r['buildings'] ?? 'all';
    ?>
    <fieldset data-scope>
        <legend>Portal building access</legend>
        <label><input type="radio" name="scope" value="all" <?php checked($scope, 'all'); ?>> All buildings, including future additions</label>
        <label><input type="radio" name="scope" value="selected" <?php checked(is_array($scope)); ?>> Selected buildings only</label>
        <p>Selected buildings support inventory viewing, creating quotes and handling reservations. Sales desk data, reports, presentations and office-wide changes require all buildings.</p>
        <div class="pera-grid">
            <?php foreach ($buildings as $building) : ?>
                <label><input type="checkbox" name="buildings[]" value="<?php echo (int)$building->ID; ?>" <?php checked(is_array($scope) && in_array((int)$building->ID,$scope,true)); ?>> <?php echo esc_html($building->post_title); ?></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <input type="hidden" name="complete" value="1">
    <?php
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
<?php if (!$new) : ?>
<div class="pera-row pm-filters">
    <h2 class="pera-heading">Staff accounts</h2>
    <?php if ($canCreate) : ?>
        <a class="pera-btn pera-btn--primary" href="<?php echo esc_url(self::url('users', ['new'=>1])); ?>">+ Add user</a>
    <?php else : ?>
        <p>Account creation requires user-creation permission on a single-site installation. Existing accounts can be reviewed below.</p>
    <?php endif; ?>
</div>
<form method="get" action="<?php echo esc_url(self::url('users')); ?>" class="pera-row pm-filters">
    <label class="pera-field">Search staff
        <input class="pera-input" type="search" name="staff_search" value="<?php echo esc_attr($search); ?>" placeholder="Name, email or username">
    </label>
    <label class="pera-field">Account status
        <select class="pera-input" name="staff_status">
            <option value="">All staff</option>
            <?php foreach ($statuses as $key=>$label) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($status,$key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="pera-btn pera-btn--secondary">Filter</button>
    <?php if ($search !== '' || $status !== '') : ?><a href="<?php echo esc_url(self::url('users')); ?>">Clear filters</a><?php endif; ?>
</form>
<p>Staff accounts include existing staff roles and managed Pera accounts. Public Lead and Client accounts are not shown. Existing roles retain their current permissions until explicitly enrolled.</p>
<?php if (!$staff) : ?><p>No matching staff accounts.</p><?php endif; ?>
<?php foreach ($staff as $person) :
    $record = Staff::record($person->ID);
    $accountStatus = Staff::directoryStatus($person);
    if (!Staff::editable($person)) :
        $roles = array_map(static fn($role)=>wp_roles()->roles[$role]['name'] ?? $role, $person->roles);
        ?>
        <details class="pera-card">
            <summary><?php echo esc_html($person->display_name . ' · ' . $statuses[$accountStatus]); ?></summary>
            <p><?php echo esc_html($person->user_email . ' · ' . implode(', ', $roles)); ?></p>
            <?php if ($accountStatus === 'legacy') : ?>
                <p>This account still uses its existing WordPress role. To manage individual application permissions, enroll it below. The account, email, password and user ID are retained, but its role and all previous role-based permissions are replaced. Existing manager and specialist workflows may no longer be available.</p>
                <form method="post" class="pera-stack" data-policy>
                    <?php $hidden($person, $record); $fields([]); ?>
                    <label><input type="checkbox" name="confirm" value="yes" required> Confirm the selected application permissions</label>
                    <label><input type="checkbox" name="replace_legacy" value="yes" required> Replace the existing role and sign out all devices</label>
                    <button class="pera-btn pera-btn--primary" name="staff_action" value="enroll">Enroll existing account</button>
                </form>
            <?php else : ?>
                <p>Protected account or unsupported role. Its permissions cannot be changed here.</p>
            <?php endif; ?>
        </details>
        <?php
        continue;
    endif;
    $active = !empty($record['active']);
    $access = [];
    if ($active && !empty($record['rules']['crm'])) $access[] = 'CRM';
    if ($active && !empty($record['rules']['portal'])) $access[] = 'Portal';
    if ($active && !empty($record['rules']['website'])) $access[] = 'Website';
    ?>
    <details class="pera-card">
        <summary><?php echo esc_html($person->display_name . ' · ' . ($active ? implode(' + ', $access) : 'Paused')); ?></summary>
        <p><?php echo esc_html($person->user_email); ?> · <?php echo !empty($record['invited']) ? 'Last setup request ' . esc_html(wp_date('j M Y H:i', $record['invited'])) : 'No setup link sent from Manage'; ?></p>
        <?php $last = get_user_meta($person->ID,'_pera_login_'.get_current_blog_id(),true); ?>
        <p>Last sign-in · <?php echo $last ? esc_html(wp_date('j M Y H:i',(int)$last)) : 'None recorded'; ?></p>
        <?php if (!empty($record['previous_role'])) : ?><p>Enrolled from <?php echo esc_html($record['previous_role']); ?></p><?php endif; ?>
        <?php if (!is_multisite() || is_super_admin()) : ?>
            <form method="post" class="pera-row pm-filters">
                <?php $hidden($person, $record); ?>
                <label class="pera-field">Display name<input class="pera-input" name="person" required maxlength="250" value="<?php echo esc_attr($person->display_name); ?>"></label>
                <button class="pera-btn pera-btn--secondary" name="staff_action" value="profile">Save name</button>
            </form>
        <?php endif; ?>
        <?php if (!is_multisite() || is_super_admin()) : ?>
            <form method="post" class="pera-row pm-filters">
                <?php $hidden($person,$record); ?>
                <span>Sessions · <?php echo count(WP_Session_Tokens::get_instance($person->ID)->get_all()); ?></span>
                <button class="pera-btn pera-btn--secondary" name="staff_action" value="logout">Sign out all devices</button>
            </form>
        <?php endif; ?>
        <details><summary>Recent access changes</summary>
            <?php foreach (array_reverse($record['history'] ?? []) as $event) : ?>
                <p><?php echo esc_html(wp_date('j M Y H:i',$event['time']).' · '.$event['action'].' · Admin #'.$event['actor']);
                if ($event['added']) echo esc_html(' · Granted '.implode(', ',$event['added']));
                if ($event['removed']) echo esc_html(' · Removed '.implode(', ',$event['removed']));
                if (!empty($event['scope'])) echo esc_html(' · Buildings '.implode(', ',(array)$event['scope'])); ?></p>
            <?php endforeach; ?>
        </details>
        <form class="pera-stack" method="post" data-policy>
            <?php $hidden($person, $record); $fields($record); ?>
            <label><input type="checkbox" name="confirm" value="yes" required> Confirm employee permissions</label>
            <button class="pera-btn pera-btn--primary" name="staff_action" value="update"><?php echo $active ? 'Update access' : 'Resume access'; ?></button>
        </form>
        <?php if ($active) : ?>
            <?php if (!is_multisite() || is_super_admin()) : ?>
            <form class="pera-row pm-filters" method="post">
                <?php $hidden($person, $record); ?>
                <label><input type="checkbox" name="confirm" value="yes" required> Email a new password setup link to this account</label>
                <button class="pera-btn pera-btn--secondary" name="staff_action" value="invite">Send password setup / reset link</button>
            </form>
            <?php endif; ?>
            <form method="post">
                <?php $hidden($person, $record); ?>
                <p>Pausing removes these application grants. <?php if (!is_multisite() || is_super_admin()) echo 'All WordPress sessions for this user will end.'; ?> The account and records are retained. Single-site WordPress password sign-in is paused.</p>
                <button class="pera-btn pera-btn--secondary" name="staff_action" value="pause">Pause access</button>
            </form>
        <?php endif; ?>
    </details>
<?php endforeach; ?>
<?php else : ?>
<a href="<?php echo esc_url(self::url('users')); ?>">← Back to staff accounts</a>
<h2 class="pera-heading">Add user</h2>
<?php if (!$canCreate) : ?>
    <p>Account creation here is unavailable for this installation or your permissions. An authorised WordPress administrator must create the dedicated staff account first.</p>
<?php else : ?>
    <form method="get" action="<?php echo esc_url(self::url('users')); ?>" class="pera-row pm-filters">
        <input type="hidden" name="new" value="1">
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
    <form method="post" class="pera-stack" data-policy>
        <?php wp_nonce_field('pera_staff'); ?>
        <p>The employee signs in using their work email. Send a password setup link from their account after creation.</p>
        <div class="pera-grid">
            <label class="pera-field">Full name<input class="pera-input" name="person" required maxlength="250" autocomplete="off"></label>
            <label class="pera-field">Work email<input class="pera-input" name="email" type="email" required autocomplete="off"></label>
        </div>
        <?php if ($seed) : ?><p>Review the choices copied from <?php echo esc_html($seed['name']); ?>. Later template edits will leave this account unchanged.</p><?php endif; ?>
        <?php $fields($seed ?? []); ?>
        <label><input type="checkbox" name="confirm" value="yes" required> I approve the selected application access now. I will send the setup link separately.</label>
        <div><button class="pera-btn pera-btn--primary" name="staff_action" value="create">Create staff account</button></div>
    </form>
<?php endif; ?>

<?php endif; // Staff directory or create view. ?>
