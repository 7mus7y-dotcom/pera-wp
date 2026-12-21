<?php
use Pera\Core\AccessPlans;

defined('ABSPATH') || exit;
if (!current_user_can('manage_options') || !current_user_can('pera_access_manage_dashboard')) {
    wp_die('Administrator access required.', '', ['response' => 403]);
}
$saved = AccessPlans::saved();
$plans = AccessPlans::presets() + $saved;
$id = is_string($_GET['plan'] ?? null) ? sanitize_key(wp_unslash($_GET['plan'])) : '';
if (!isset($plans[$id])) $id = 'advisor';
$team = class_exists('Pera\Core\Staff') && !isset($_GET['plan']) && !isset($_GET['result']);
?>
<nav class="pera-row pm-filters" aria-label="Access management">
    <a class="pera-btn <?php echo $team ? 'pera-btn--primary' : 'pera-btn--secondary'; ?>" href="<?php echo esc_url(self::url('users')); ?>">Staff accounts</a>
    <a class="pera-btn <?php echo !$team ? 'pera-btn--primary' : 'pera-btn--secondary'; ?>" href="<?php echo esc_url(self::url('users', ['plan'=>$id])); ?>">Permission templates</a>
</nav>
<?php
if ($team) {
    require __DIR__ . '/staff.php';
    return;
}
$rules = $plans[$id]['rules'];
$labels = ['crm' => 'CRM', 'portal' => 'Portal', 'website' => 'Website'];
$toggle = static function ($key, $label) use ($rules) {
    echo '<label><input type="checkbox" name="keys[]" value="' . esc_attr($key) . '" '
        . checked(isset($rules[$key]), true, false) . '> ' . esc_html($label) . '</label>';
};
?>
<p>Plan staff permissions before inviting anyone. Only the CRM, Portal and quote creation choices can be copied to a new staff account after review. Saving one leaves every account and your administrator access unchanged.</p>
<?php if (in_array($_GET['result'] ?? '', ['save','update','delete'], true)) : ?>
    <p class="pera-notice" role="status"><?php echo $_GET['result'] === 'delete' ? 'Template deleted.' : 'Template saved.'; ?></p>
<?php endif; ?>
<form method="get" action="<?php echo esc_url(self::url('users')); ?>" class="pera-row pm-filters">
    <label class="pera-field">Access template
        <select name="plan" class="pera-input">
        <?php foreach ($plans as $key => $plan) : ?>
            <option value="<?php echo esc_attr($key); ?>" <?php selected($key, $id); ?>><?php echo esc_html($plan['name']); ?></option>
        <?php endforeach; ?>
        </select>
    </label>
    <button class="pera-btn pera-btn--secondary">Load template</button>
    <a class="pera-btn pera-btn--secondary" href="<?php echo esc_url(self::url('users', ['from'=>$id])); ?>">Review loaded template for new staff</a>
</form>
<form id="pm-access" method="post" action="<?php echo esc_url(self::url('users')); ?>">
    <?php wp_nonce_field('pera_core_plans'); ?>
    <input type="hidden" name="plan" value="<?php echo esc_attr($id); ?>">
    <input type="hidden" name="revision" value="<?php echo esc_attr(AccessPlans::revision($saved)); ?>">
    <div class="pera-grid pm-stats">
    <?php foreach ($labels as $app => $label) : ?>
        <div class="pera-card pm-action">
            <?php $toggle($app, $label); ?>
            <output data-preview="<?php echo esc_attr($app); ?>" aria-live="polite"></output>
        </div>
    <?php endforeach; ?>
    </div>
    <p>Switch on an application, then choose its modules and actions. Disabled sections are excluded when you save.</p>
    <?php foreach (AccessPlans::permissions()->catalog() as $app => $modules) : ?>
        <section data-app="<?php echo esc_attr($app); ?>">
            <h2 class="pera-heading"><?php echo esc_html($labels[$app]); ?></h2>
            <div class="pm-table-wrap">
                <table class="pera-table pm-table" aria-label="<?php echo esc_attr($labels[$app]); ?>">
                    <thead><tr><th scope="col">Module</th><th scope="col">Allowed actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($modules as $module => $actions) : ?>
                        <tr>
                            <td><?php $toggle("$app.$module", ucwords(str_replace('_', ' ', $module))); ?></td>
                            <td><div class="pera-row">
                            <?php foreach ($actions as $action) $toggle("$app.$module.$action", ucfirst($action)); ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
    <h2 class="pera-heading">Save template</h2>
    <div class="pera-row pm-filters">
        <label class="pera-field">Template name
            <input class="pera-input" name="name" required maxlength="60" placeholder="e.g. Yeşilköy sales team" value="<?php echo esc_attr($saved[$id]['name'] ?? ''); ?>">
        </label>
        <?php if (isset($saved[$id])) : ?>
            <button class="pera-btn pera-btn--primary" name="operation" value="update">Update template</button>
        <?php endif; ?>
        <button class="pera-btn <?php echo isset($saved[$id]) ? 'pera-btn--secondary' : 'pera-btn--primary'; ?>" name="operation" value="save">Save as new template</button>
    </div>
    <?php if (isset($saved[$id])) : ?>
        <details><summary>Remove template</summary>
            <label><input type="checkbox" name="confirm" value="yes"> Delete this saved template</label>
            <button class="pera-btn pera-btn--secondary" name="operation" value="delete" formnovalidate>Delete</button>
        </details>
    <?php endif; ?>
</form>
<script src="<?php echo esc_url(plugin_dir_url(dirname(__DIR__) . '/pera-manage.php') . 'assets/access.js' . '?ver=' . md5_file(dirname(__DIR__) . '/assets/access.js')); ?>" defer></script>
